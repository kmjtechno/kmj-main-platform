import test from 'node:test'
import assert from 'node:assert/strict'
import { Readable } from 'node:stream'
import { EventEmitter } from 'node:events'
import https from 'node:https'
import { resumeStagedSales } from './codebridge-resume-sales.mjs'

const target = '54eb663e241ebf209dd354015be7720c8b5b5d39'
const live = 'platform-3b0736e621a4'
const start = 'supervisor_main_platform_public_receipt_refresh'
const good = { status: 'FRESH_PASS', ageSeconds: 20 }
const form = '<form method="post" action="https://staging.kmjtechno.com/contact-sales">' +
  ['_token','reference','product','consent','email','details'].map(name =>
    '<input name="' + name + '" value="do-not-return">').join('') + '</form>'

function fixture(t) {
  const f = {
    calls: [], routes: [], stage: { currentSha: target, approvedSha: target,
      currentProductionRelease: live, productionUnchanged: true, unitInstalled: true,
      blockers: ['STAGING_BASELINE_DRIFT'] },
    live: { currentRelease: live, releaseUnit: { activeState: 'inactive' }, nginxActive: true, phpFpmActive: true },
    evidence: { schema: 'kmj.elite.release-receipt-readback.v1', mode: 'READ_ONLY',
      liveRelease: live, stagingSha: target, activationAuthorized: false, receipts: {},
      approvedSha: target, expectedCurrentRelease: live },
    status: { ready: true, reason: 'PINNED_UNIT_VERIFIED', activeState: 'failed', productionActivation: false },
    starts: () => f.calls.filter(c => c.name === start),
    async callTool(call) {
      f.calls.push(call)
      const reply = response => ({structuredContent: {response: structuredClone(response)}})
      switch (call.name) {
        case 'github_commits': return reply({ commits: [{sha: f.ref ?? target}] })
        case 'supervisor_main_platform_staging_status': return reply(f.stage)
        case 'supervisor_main_platform_production_status': return reply(f.live)
        case 'supervisor_main_platform_receipt_readback': return reply(f.evidence)
        case 'supervisor_main_platform_public_receipt_refresh_status':
          f.drift?.()
          return reply(f.status)
        case start:
          if (f.drop) throw Error('do-not-return')
          return reply({accepted:true, productionActivation:false})
        default: throw Error('unexpected tool')
      }
    }
  }
  t.mock.method(https, 'get', (url, opts, callback) => {
    assert.equal(opts.rejectUnauthorized, true)
    assert.equal(new URL(url).origin, 'https://staging.kmjtechno.com')
    const path = new URL(url).pathname
    f.routes.push(path)
    const request = new EventEmitter()
    const sales = path === '/contact-sales'
    const response = Readable.from([Buffer.from(sales ? f.html ?? form : 'ok')])
    response.statusCode = sales ? f.code ?? 200 : 200
    response.headersDistinct = { 'x-kmj-deploy-sha': sales ? f.values ?? [target] : [target] }
    queueMicrotask(() => f.tls ? request.emit('error', Error('do-not-return')) : callback(response))
    return request
  })
  return f
}

for (const [name, mutate] of [
  ['404', f => { f.code = 404 }], ['redirect', f => { f.code = 302 }],
  ['HTML fallback', f => { f.html = 'ok' }], ['comment', f => { f.html = '<!--' + form + '-->' }],
  ['foreign form', f => { f.html = form.replace('staging.', 'other.') }],
  ['oversized page', f => { f.html = form + 'x'.repeat(262145) }],
  ['TLS error', f => { f.tls = true }], ['missing header', f => { f.values = [] }],
  ['duplicate SHA', f => { f.values = [target,target] }], ['short SHA', f => { f.values = [target.slice(0,12)] }],
  ['old stage', f => { f.stage.currentSha = '0'.repeat(40) }],
  ['wrong live', f => { f.live.currentRelease = 'platform-123456789abc' }],
  ['wrong ref', f => { f.ref = 'a'.repeat(40) }],
  ['additional blocker', f => { f.stage.blockers.push('OTHER') }],
  ['unknown HTTPS', f => { f.evidence.stagingSha = null }],
  ['wrong response', f => { f.evidence.mode = 'UNTRUSTED' }],
  ['service busy', f => { f.status.activeState = 'activating' }],
  ['last-minute drift', f => { f.drift = () => { f.stage.currentSha = '0'.repeat(40) } }]
]) test('blocks ' + name + ' without writes', async t => {
  const f = fixture(t)
  mutate(f)
  const r = await resumeStagedSales(f, { refresh:true })
  assert.equal(r.state, 'BLOCKED')
  assert.equal(f.starts().length, 0)
  assert.equal(r.activationAuthorized, false)
  assert.doesNotMatch(JSON.stringify(r), /do-not-return/)
  assert.ok(!f.calls.some(c => /deploy|activate|migrat|approval/.test(c.name)))
})

test('read-only default, explicit refresh once and no production approval', async t => {
  const f = fixture(t)
  assert.equal((await resumeStagedSales(f)).state, 'REFRESH_REQUIRED')
  assert.deepEqual(f.routes, ['/', '/products', '/login', '/contact-sales'])
  assert.equal(f.starts().length, 0)
  assert.equal((await resumeStagedSales(f, {refresh:true})).state, 'REFRESH_REQUESTED')
  assert.deepEqual(f.starts(), [{name:start, arguments:{
    device:'kmj-elite-main-platform', project:'kmj-main-platform', confirmation:'REFRESH_FIXED_PUBLIC_RECEIPTS'}}])
})

test('old approval cannot verify target receipts, fresh bound pair prevents a start', async t => {
  const f = fixture(t)
  f.evidence.receipts = { 'staging-origin':good, 'public-qa':good }
  f.evidence.approvedSha = 'b'.repeat(40)
  assert.equal((await resumeStagedSales(f)).readbackBound, false)
  f.evidence.approvedSha = target
  assert.equal((await resumeStagedSales(f, {refresh:true})).state, 'PUBLIC_RECEIPTS_VERIFIED')
  f.evidence.receipts['public-qa'] = { ...good, ageSeconds: 14401 }
  assert.equal((await resumeStagedSales(f)).state, 'REFRESH_REQUIRED')
  assert.equal(f.starts().length, 0)
})

test('unknown result never causes retry', async t => {
  const f = fixture(t)
  f.drop = true
  const r = await resumeStagedSales(f, {refresh:true})
  assert.equal(r.state, 'REFRESH_UNVERIFIED')
  assert.equal(r.retry, 'READ_STATUS_ONLY')
  assert.equal(f.starts().length, 1)
})

test('rejects unsupported parameters before network access', async t => {
  const f = fixture(t)
  for (const opt of [null,{apply:true},{refresh:'yes'}, {target}, {production:live}])
    assert.equal((await resumeStagedSales(f,opt)).reason,'INVALID_OPTIONS')
  assert.equal(f.calls.length + f.routes.length, 0)
})
