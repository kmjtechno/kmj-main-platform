import test from 'node:test'
import assert from 'node:assert/strict'
import { approvedStage } from './codebridge-approved-stage.mjs'

const target = 'a'.repeat(40)
const previous = 'b'.repeat(40)
const production = 'platform-cccccccccccc'
const plan = { target, previous, production, apply: true }
const status = 'supervisor_main_platform_staging_status'
const deploy = 'supervisor_main_platform_staging_deploy'
const receipt = 'supervisor_main_platform_receipt_readback'
const project = { device: 'kmj-elite-main-platform', project: 'kmj-main-platform' }
const expectedJobs = [
  'Check owner approval before staging promotion',
  'Verify candidate for staging',
  'Locked landing and Super Admin responsive browser acceptance / synthetic-owner-browser',
  'Disposable PostgreSQL full-feature migration and rollback / migration-rollback',
  'Staging owner, passkey and commerce acceptance / Verify authenticated surfaces for approved staging commit'
]
const success = { status: 'completed', conclusion: 'success' }
function fixture() {
  const stage = {
    approvedSha: target, expectedCurrentSha: previous, currentSha: previous,
    expectedProductionRelease: production, currentProductionRelease: production,
    approvalDigest: 'b'.repeat(64), productionUnchanged: true, unitInstalled: true,
    stagingPolicyContract: 'approval-gated-digests-v2', ready: true, blockers: []
  }
  const live = { currentRelease: production, nginxActive: true, phpFpmActive: true,
                 releaseUnit: { activeState: 'inactive' } }
  const runs = ['Staging Promotion Gate', 'Verify Foundation', 'Server Infrastructure CI']
    .map((name, id) => ({ name, id: id+1, ...success, head_branch:'main', event:'push', head_sha:target }))
  const jobs = expectedJobs.map(name => ({ name, ...success }))
  const calls = []
  const f = { stage, live, runs, jobs, calls,
    starts: () => calls.filter(c => c.name === deploy),
    async callTool(call) {
      calls.push(call)
      const { name, arguments: args } = call
      const reply = data => ({ structuredContent: structuredClone(data) })
      if (f.fail === name) throw Error('private error detail')
      if (name === status) {
        if (calls.filter(c => c.name === status).length === 2) f.change?.()
        return reply(stage)
      }
      if (name === 'supervisor_main_platform_production_status') return reply(live)
      if (name === 'github_commits') return reply({commits:[{sha:args.ref === f.stale ? previous : target}]})
      if (name === 'github_actions_runs') return reply({runs})
      if (name === 'github_actions_run_jobs') return {content:[{text:JSON.stringify({jobs})}]}
      if (name === deploy) {
        if (f.onStart) return f.onStart()
        stage.currentSha = target
        stage.ready = false
        return reply({accepted:true})
      }
      if (name === receipt) return reply({ response: { schema:'kmj.elite.release-receipt-readback.v1',
        stagingSha:f.observed ?? null, liveRelease:production } })
      throw Error('unexpected tool')
    }
  }
  return f
}

for (const [reason, mutate] of [
  ['OWNER_STAGING_APPROVAL_REQUIRED', f => f.stage.approvedSha = previous],
  ['STAGING_DRIFT', f => f.stage.currentSha = 'd'.repeat(40)],
  ['PRODUCTION_DRIFT', f => f.live.currentRelease = 'platform-000000000000'],
  ['SERVICE_STATE', f => f.live.phpFpmActive = false],
  ['SERVICE_STATE', f => f.live.releaseUnit.activeState = 'activating'],
  ['SUPERVISOR_NOT_READY', f => f.stage.ready = false],
  ['SUPERVISOR_NOT_READY', f => f.stage.blockers = ['drift']],
  ['SUPERVISOR_NOT_READY', f => f.stage.productionUnchanged = false],
  ['SUPERVISOR_NOT_READY', f => f.stage.approvalDigest = 'bad'],
  ['SOURCE_DRIFT', f => f.stale = 'refs/heads/main'],
  ['SOURCE_DRIFT', f => f.stale = 'refs/heads/staging-approved'],
  ['CI_NOT_GREEN', f => f.runs.push({...f.runs[0],id:9,status:'in_progress'})],
  ['CI_NOT_GREEN', f => f.runs[1].head_sha = previous],
  ['STAGING_GATE_INCOMPLETE', f => f.jobs.pop()],
  ['STAGING_GATE_INCOMPLETE', f => f.jobs[0].conclusion = 'skipped'],
  ['APPROVAL_CHANGED', f => f.change = () => { f.stage.approvalDigest = 'a'.repeat(64) }],
  ['TOOL_EVIDENCE_UNAVAILABLE', f => f.fail = 'github_actions_runs']
]) test(reason + ' ' + mutate, async () => {
  const f = fixture()
  mutate(f)
  assert.deepEqual(await approvedStage(f, plan), { state:'BLOCKED', reason })
  assert.equal(f.starts().length, 0)
})

test('no side effects from a malformed or implicit request', async () => {
  const f = fixture()
  for (const change of [{target:'main'}, {previous:target}, {apply:'true'}, {production:'current'}])
    assert.equal((await approvedStage(f, {...plan, ...change})).reason,'INVALID_PLAN')
  assert.equal(f.calls.length,0)
  assert.equal((await approvedStage(f,{target,previous,production})).state,'READY')
  assert.equal(f.starts().length,0)
})

test('only the fixed staging unit may be started, never twice', async () => {
  const f = fixture()
  const result = await approvedStage(f,plan)
  assert.equal(result.state,'STAGING_POINTER_MATCH')
  assert.equal(result.https,'UNVERIFIED')
  f.observed = target
  assert.equal((await approvedStage(f,plan)).https,'OBSERVED_SHA_MATCH')
  assert.deepEqual(f.starts(),[{name:deploy,arguments:{...project,approvedSha:target,
    expectedCurrentSha:previous,confirmation:'DEPLOY_APPROVED_STAGING_RELEASE'}}])
  assert.ok(f.calls.every(c => [status,deploy,receipt,'supervisor_main_platform_production_status',
    'github_commits','github_actions_runs','github_actions_run_jobs'].includes(c.name)))
})
test('another client completed during checks', async () => {
  const f = fixture()
  f.change = () => { f.stage.currentSha = target }
  f.observed = previous
  assert.equal((await approvedStage(f,plan)).https,'MISMATCH_OR_UNTRUSTED')
  assert.equal(f.starts().length,0)
})
test('lost start response uses readback without repeating', async () => {
  const f = fixture()
  f.onStart = () => { f.stage.currentSha = target; throw Error('dropped') }
  f.fail = receipt
  assert.equal((await approvedStage(f,plan)).https,'UNVERIFIED')
  assert.equal(f.starts().length,1)
})
test('unreadable post-start status cannot certify deployment', async () => {
  const f = fixture()
  f.onStart = () => { f.fail = status; return { structuredContent:{accepted:true} } }
  assert.equal((await approvedStage(f,plan)).state,'REQUEST_UNVERIFIED')
  assert.equal(f.starts().length,1)
})
test('ack with unchanged pointer is unverified', async t => {
  t.mock.method(globalThis, 'setTimeout', callback => callback())
  const f = fixture()
  f.onStart = () => ({ structuredContent:{accepted:true} })
  assert.equal((await approvedStage(f,plan)).state,'REQUEST_UNVERIFIED')
  assert.equal(f.starts().length,1)
})
test('transient start lock is read through without a second deploy', async t => {
  const f = fixture()
  f.onStart = () => { f.stage.ready = false; return { structuredContent:{accepted:true} } }
  t.mock.method(globalThis,'setTimeout',callback => { f.stage.currentSha = target; callback() })
  assert.equal((await approvedStage(f,plan)).state,'STAGING_POINTER_MATCH')
  assert.equal(f.starts().length,1)
})
