/**
 * Single Main Platform staging action for an authenticated CodeBridge MCP client.
 * The caller pins all three release identities independently of the server response.
 * Only a locally recorded owner approval can open the existing Supervisor gate.
 * No credentials, production actions, migrations, or arbitrary command execution.
 */
export async function approvedStage(client, { target, previous, production, apply = false }) {
  const project = { device: 'kmj-elite-main-platform', project: 'kmj-main-platform' }
  const repository = 'kmjtechno/kmj-main-platform'
  const supervisor = 'supervisor_main_platform_'
  const sha = value => typeof value === 'string' && /^[0-9a-f]{40}$/.test(value)
  const blocked = reason => ({ state: 'BLOCKED', reason })
  if (!sha(target) || !sha(previous) || target === previous ||
      typeof production !== 'string' || !/^platform-[0-9a-f]{12}$/.test(production) ||
      typeof apply !== 'boolean') return blocked('INVALID_PLAN')

  async function call(name, args) {
    const result = await client.callTool({ name, arguments: args })
    if (!result || result.isError) throw new Error('TOOL_FAILURE')
    const value = result.structuredContent ?? JSON.parse(result.content[0].text)
    if (!value || value.error_code || value.error) throw new Error('TOOL_RESPONSE')
    return value
  }
  async function snapshot() {
    const [stage, live] = await Promise.all([
      call(supervisor + 'staging_status', project),
      call(supervisor + 'production_status', project)
    ])
    if (live.currentRelease !== production || stage.currentProductionRelease !== production)
      return blocked('PRODUCTION_DRIFT')
    if (live.nginxActive !== true || live.phpFpmActive !== true ||
        live.releaseUnit?.activeState !== 'inactive') return blocked('SERVICE_STATE')
    if (stage.currentSha === target) return { state: 'POINTER_MATCH' }
    if (stage.currentSha !== previous) return blocked('STAGING_DRIFT')
    if (stage.approvedSha !== target) return blocked('OWNER_STAGING_APPROVAL_REQUIRED')
    if (stage.expectedCurrentSha !== previous || stage.expectedProductionRelease !== production ||
        stage.productionUnchanged !== true || stage.stagingPolicyContract !== 'approval-gated-digests-v2' ||
        stage.unitInstalled !== true || stage.ready !== true ||
        !Array.isArray(stage.blockers) || stage.blockers.length !== 0 ||
        typeof stage.approvalDigest !== 'string' || !/^[a-f0-9]{64}$/.test(stage.approvalDigest))
      return blocked('SUPERVISOR_NOT_READY')
    return { state: 'READY', digest: stage.approvalDigest }
  }
  async function verifySource() {
    const [main, approved, history] = await Promise.all([
      call('github_commits', { repository, ref: 'refs/heads/main', limit: 1 }),
      call('github_commits', { repository, ref: 'refs/heads/staging-approved', limit: 1 }),
      call('github_actions_runs', { repository, branch: 'main', limit: 50 })
    ])
    if (main.commits?.[0]?.sha !== target || approved.commits?.[0]?.sha !== target)
      return 'SOURCE_DRIFT'
    const names = ['Staging Promotion Gate', 'Verify Foundation', 'Server Infrastructure CI']
    const latest = names.map(name => history.runs.filter(run =>
      run.name === name && run.head_sha === target && run.head_branch === 'main' &&
      run.event === 'push').sort((a, b) => b.id - a.id)[0])
    const green = item => item?.status === 'completed' && item.conclusion === 'success'
    if (!latest.every(green) || !latest.every(item => Number.isSafeInteger(item.id)))
      return 'CI_NOT_GREEN'
    const gate = await call('github_actions_run_jobs', { repository, runId: latest[0].id })
    const required = [
      'Check owner approval before staging promotion',
      'Verify candidate for staging',
      'Locked landing and Super Admin responsive browser acceptance / synthetic-owner-browser',
      'Disposable PostgreSQL full-feature migration and rollback / migration-rollback',
      'Staging owner, passkey and commerce acceptance / Verify authenticated surfaces for approved staging commit'
    ]
    if (!gate.jobs.every(green) || required.some(name => !gate.jobs.some(job => job.name === name)))
      return 'STAGING_GATE_INCOMPLETE'
  }
  async function readback() {
    let https = 'UNVERIFIED'
    try {
      const record = await call(supervisor + 'receipt_readback', project)
      const receipt = record.response ?? record
      if (receipt.schema === 'kmj.elite.release-receipt-readback.v1' &&
          receipt.liveRelease === production && receipt.stagingSha === target)
        https = 'OBSERVED_SHA_MATCH'
      else if (receipt.stagingSha) https = 'MISMATCH_OR_UNTRUSTED'
    } catch { /* The pointer alone never certifies HTTPS or customer QA. */ }
    return { state: 'STAGING_POINTER_MATCH', target, https, publicQa: 'REQUIRED', ownerQa: 'REQUIRED' }
  }

  let attempted = false
  try {
    const initial = await snapshot()
    if (initial.state === 'POINTER_MATCH') return readback()
    if (initial.state !== 'READY') return initial
    const reason = await verifySource()
    if (reason) return blocked(reason)
    const fresh = await snapshot()
    if (fresh.state === 'POINTER_MATCH') return readback()
    if (fresh.state !== 'READY') return fresh
    if (fresh.digest !== initial.digest) return blocked('APPROVAL_CHANGED')
    if (!apply) return { state: 'READY', target }
    attempted = true
    // Even if the response is lost, never send a second start in this invocation.
    try {
      await call(supervisor + 'staging_deploy', {
        ...project, approvedSha: target, expectedCurrentSha: previous,
        confirmation: 'DEPLOY_APPROVED_STAGING_RELEASE'
      })
    } catch { /* Reconcile the actual pointer. Do not assume success or retry. */ }
    for (const ms of [0, 1500, 3000, 5000, 8000]) {
      if (ms) await new Promise(resolve => setTimeout(resolve, ms))
      const current = await snapshot()
      if (current.state === 'POINTER_MATCH') return readback()
      // The unit can briefly hold its start lock while the old pointer is visible.
      // Re-read only. Never send a second activation while that lock is held.
      if (current.reason === 'SUPERVISOR_NOT_READY') continue
      if (current.state === 'BLOCKED') return { ...current, attempted: true }
      if (current.digest !== initial.digest) return { ...blocked('APPROVAL_CHANGED'), attempted: true }
    }
    return { state: 'REQUEST_UNVERIFIED', target, retry: 'READ_STATUS_ONLY' }
  } catch {
    return attempted ? { state: 'REQUEST_UNVERIFIED', target, retry: 'READ_STATUS_ONLY' }
                     : blocked('TOOL_EVIDENCE_UNAVAILABLE')
  }
}
