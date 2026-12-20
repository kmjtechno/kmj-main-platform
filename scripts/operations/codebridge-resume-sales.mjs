/**
 * Resume the deployed sales candidate. The only optional write is the fixed
 * public receipt refresh. This module never imports the staging switch.
 */
import https from 'node:https'

const target = '54eb663e241ebf209dd354015be7720c8b5b5d39'
const production = 'platform-3b0736e621a4'
const scope = { device: 'kmj-elite-main-platform', project: 'kmj-main-platform' }
const repository = 'kmjtechno/kmj-main-platform'
const origin = 'https://staging.kmjtechno.com'
const routes = ['/', '/products', '/login', '/contact-sales']

async function probe(route) {
  // Direct GET, no redirects, cookies, credentials or request body.
  const response = await new Promise((resolve, reject) => {
    https.get(origin + route, {
      agent: false, rejectUnauthorized: true, signal: AbortSignal.timeout(10000),
      maxHeaderSize: 65536, headers: { 'Cache-Control': 'no-cache', Accept: 'text/html' }
    }, resolve).once('error', reject)
  })
  try {
    const status = response.statusCode
    if (status !== 200) return { route, status, issue: 'HTTP_STATUS' }
    const values = response.headersDistinct['x-kmj-deploy-sha']
    if (values?.length !== 1 || values[0] !== target) return { route, status, issue: 'DEPLOY_SHA' }
    if (route === '/contact-sales') {
      const chunks = []
      let size = 0
      for await (const chunk of response) {
        size += chunk.length
        if (size > 262144) return { route, status, issue: 'OVERSIZE' }
        chunks.push(chunk)
      }
      const html = Buffer.concat(chunks).toString('utf8').replace(/<!--[\s\S]*?-->/g, '')
      const form = html.match(/<form\s+method="post"\s+action="(?:https:\/\/staging\.kmjtechno\.com)?\/contact-sales"[^>]*>([\s\S]*?)<\/form>/i)?.[1]
      if (!form || !['_token', 'reference', 'product', 'email', 'details', 'consent'].every(
        name => form.includes('name="' + name + '"'))) return { route, status, issue: 'SALES_FORM' }
    }
    return { route, status, issue: null }
  } finally { response.destroy() }
}

export async function resumeStagedSales(client, options = {}) {
  const base = { target, production, ownerQa: 'REQUIRED', activationAuthorized: false }
  const blocked = (reason, extra = {}) => ({ ...base, state: 'BLOCKED', reason, ...extra })
  if (!options || Object.getPrototypeOf(options) !== Object.prototype ||
      Object.keys(options).some(k => k !== 'refresh') ||
      (Object.hasOwn(options, 'refresh') && typeof options.refresh !== 'boolean'))
    return blocked('INVALID_OPTIONS')
  const refresh = Object.hasOwn(options, 'refresh') && options.refresh
  async function call(name, args = scope) {
    const result = await client.callTool({ name, arguments: { ...args } })
    if (!result || result.isError) throw Error('tool')
    const record = result.structuredContent ?? JSON.parse(result.content[0].text)
    const value = record.response ?? record
    if (!value || record.error || record.error_code || value.error || value.error_code) throw Error('response')
    return value
  }
  async function check() {
    const ref = name => call('github_commits', { repository, ref: 'refs/heads/' + name, limit: 1 })
    const [stage, live, main, approved] = await Promise.all([
      call('supervisor_main_platform_staging_status'),
      call('supervisor_main_platform_production_status'), ref('main'), ref('staging-approved')
    ])
    if (stage.currentSha !== target || stage.approvedSha !== target) return 'STAGE_DRIFT'
    if (live.currentRelease !== production || stage.currentProductionRelease !== production ||
        stage.productionUnchanged !== true) return 'PRODUCTION_DRIFT'
    if (live.nginxActive !== true || live.phpFpmActive !== true ||
        live.releaseUnit?.activeState !== 'inactive') return 'SERVICE_STATE'
    if (main.commits?.[0]?.sha !== target || approved.commits?.[0]?.sha !== target) return 'SOURCE_DRIFT'
    if (stage.unitInstalled !== true || !Array.isArray(stage.blockers) ||
        stage.blockers.some(x => x !== 'STAGING_BASELINE_DRIFT')) return 'STAGING_BLOCKER'
  }
  const readOnly = { ...base, state: 'REFRESH_UNVERIFIED', retry: 'READ_STATUS_ONLY' }
  let attempted = false
  try {
    const before = await check()
    if (before) return blocked(before)
    const observations = await Promise.all(routes.map(async route => {
      try { return await probe(route) } catch { return { route, issue: 'TLS_OR_TRANSPORT' } }
    }))
    if (observations.some(r => r.issue)) return blocked('PUBLIC_ROUTE_FAILED', { observations })
    const evidence = await call('supervisor_main_platform_receipt_readback')
    if (evidence.schema !== 'kmj.elite.release-receipt-readback.v1' ||
        evidence.mode !== 'READ_ONLY' || evidence.stagingSha !== target ||
        evidence.liveRelease !== production || evidence.activationAuthorized !== false)
      return blocked('SUPERVISOR_HTTPS_UNVERIFIED')
    const status = await call('supervisor_main_platform_public_receipt_refresh_status')
    const after = await check()
    if (after) return blocked(after)
    const bound = evidence.approvedSha === target && evidence.expectedCurrentRelease === production
    const fresh = kind => {
      const receipt = evidence.receipts?.[kind]
      return receipt?.status === 'FRESH_PASS' && Number.isSafeInteger(receipt.ageSeconds) &&
        receipt.ageSeconds >= 0 && receipt.ageSeconds <= 14400
    }
    if (bound && fresh('staging-origin') && fresh('public-qa'))
      return { ...base, state: 'PUBLIC_RECEIPTS_VERIFIED' }
    if (status.ready !== true || status.reason !== 'PINNED_UNIT_VERIFIED' ||
        !['failed', 'inactive'].includes(status.activeState) || status.productionActivation !== false)
      return blocked('REFRESH_UNIT_NOT_READY')
    if (!refresh) return { ...base, state: 'REFRESH_REQUIRED', readbackBound: bound }
    attempted = true
    const ack = await call('supervisor_main_platform_public_receipt_refresh',
      { ...scope, confirmation: 'REFRESH_FIXED_PUBLIC_RECEIPTS' })
    if (ack.accepted !== true || ack.productionActivation !== false) return readOnly
    return { ...readOnly, state: 'REFRESH_REQUESTED', readbackBound: bound }
  } catch {
    return attempted ? readOnly : blocked('EVIDENCE_UNAVAILABLE')
  }
}
