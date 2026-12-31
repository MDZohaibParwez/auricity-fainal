# Online payment + GST bill tests with a stand-in for Razorpay. Started by scripts/payments-test.sh.
import json, sys, hmac, hashlib, urllib.request, urllib.error, datetime, re, itertools
from concurrent.futures import ThreadPoolExecutor
LIVE, TEST, MOCK, PIN, KEYSEC, HOOK, MCP = sys.argv[1:8]
ok = [0, 0]; ev = itertools.count(1)
def raw(url, method='GET', data=None, h=None):
    try: r = urllib.request.urlopen(urllib.request.Request(url, method=method, data=data, headers=h or {})); return r.status, r.read()
    except urllib.error.HTTPError as e: return e.code, e.read()
def req(method, path, body=None, tok=None, base=LIVE):
    h = {'content-type': 'application/json'}
    if tok: h['x-auricity-auth'] = tok
    c, b = raw(base + '/api' + path, method, json.dumps(body).encode() if body is not None else None, h)
    try: d = json.loads(b)
    except ValueError: d = {'text': b.decode()}
    d['HTTP'] = c; return d
def mock(path, body): return json.loads(raw(MOCK + path, 'POST', json.dumps(body).encode(), {'content-type': 'application/json'})[1])
def check(name, cond, info=''):
    ok[0 if cond else 1] += 1; print(('PASS ' if cond else 'FAIL ') + name + ('' if cond else '   ' + str(info)[:500]))
def hook(event, pay, eid=None, secret=HOOK):
    b = json.dumps({'entity': 'event', 'event': event, 'contains': ['payment'], 'payload': {'payment': {'entity': pay}}}).encode()
    return raw(LIVE + '/api/payments/webhook', 'POST', b, {'content-type': 'application/json', 'x-razorpay-event-id': eid or 'evt_%d' % next(ev), 'x-razorpay-signature': hmac.new(secret.encode(), b, hashlib.sha256).hexdigest()})
def days(iso): return round((datetime.datetime.fromisoformat(iso.replace('Z', '+00:00')) - datetime.datetime.now(datetime.timezone.utc)).total_seconds() / 86400, 2)
iso = lambda d: (datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%S.000Z')

AT = req('POST', '/auth/admin/login', {'pin': PIN})['token']
C = {'name': 'Ram Patil', 'phone': '+91 98111 11111', 'email': 'ram@x.in', 'address': 'CIDCO N-7, Sambhajinagar 431003', 'state': '27'}
BR, PR, PJ = 'auricity_broker_applications_v1', 'auricity_properties', 'auricity_projects'
items = lambda key: {x['id']: x for x in (req('GET', '/store/' + key, tok=AT)['value'] or [])}
def broker(i):
    rec = {'id': i, 'personal': {'fullName': i, 'mobile': '98%08d' % (abs(hash(i)) % 10**8), 'email': i + '@x.in'}}
    req('PUT', '/store/' + BR, {'value': [{**rec, 'status': 'approved', 'password': 'Broker2026'}]}, AT)
    return req('POST', '/auth/broker/login', {'login': i + '@x.in', 'password': 'Broker2026'}).get('token')
def order(tok, pk, price, base=LIVE, **k): return req('POST', '/payments/order', {'packageId': pk, 'price': price, 'customer': C, **k}, tok, base)
def verify(tok, o, p, sig=None, base=LIVE): return req('POST', '/payments/verify', {'id': o['id'], 'razorpay_payment_id': p['payment']['id'], 'razorpay_order_id': o['checkout']['order_id'], 'razorpay_signature': sig or p['signature']}, tok, base)
def pay(o, **k): return mock('/_pay', {'order_id': o['checkout']['order_id'], **k})

# --- off by default -----------------------------------------------------------
B1 = broker('brk1')
check('off by default', req('GET', '/packages')['value']['paymentsEnabled'] is False and order(B1, 'broker_professional', 2999)['HTTP'] == 403)
check('visitor cannot see payments or settings', req('GET', '/payments')['HTTP'] == 403 and req('PUT', '/payments/settings', {'enabled': True})['HTTP'] == 403)
r = req('PUT', '/payments/settings', {'enabled': True}, AT); check('cannot switch on without GST rate and SAC', r['HTTP'] == 400 and len(r['problems']) == 2, r)
check('wrong GSTIN refused', req('PUT', '/payments/settings', {'gstin': '27BPYPS4772R2ZB'}, AT)['HTTP'] == 400)
r = req('PUT', '/payments/settings', {'enabled': True, 'gstRate': 18, 'sac': '998365'}, AT); check('switched on', r.get('on') is True and r['mode'] == 'live', r)
check('packages page: open', req('GET', '/packages')['value']['paymentsEnabled'] is True)
req('PUT', '/store/auricity_packages', {'value': {'paymentsEnabled': True}}, AT)
check('test keys: closed for visitors, open for the admin', req('GET', '/packages', base=TEST)['value']['paymentsEnabled'] is False and req('GET', '/packages', tok=AT, base=TEST)['value']['paymentTest'] is True)

# --- broker rates are the ones in the client's Terms and Refund policy ----------
br = {x['id']: x for x in req('GET', '/packages')['value']['broker']}; docs = json.load(open('api/content/policies.json'))
check('site and policies say the same', [(br[k]['price'], br[k]['days'], br[k]['listings']) for k in ('broker_professional', 'broker_enterprise')] == [(2999, 180, 10), (5999, 365, 25)]
      and all('a six-month package with up to 10 listings for ₹2,999 and a twelve-month package with up to 25 listings for ₹5,999' in docs[k]['body'] for k in ('terms', 'refund')), br)
check('the old Enterprise price is refused', order(B1, 'broker_enterprise', 4999)['HTTP'] == 409)

# --- broker: success, amount from the server, signature --------------------------
check('needs sign-in', order(None, 'broker_professional', 2999)['HTTP'] == 401)
check('changed amount from the browser refused', order(B1, 'broker_professional', 1)['HTTP'] == 409)
check('free / unknown package refused', order(B1, 'broker_free', 0)['HTTP'] == 400 and order(B1, 'broker_xyz', 5)['HTTP'] == 400)
req('PUT', '/store/' + PR, {'value': [{'id': 'bp1', 'title': 'B1', 'images': ['/uploads/a.jpg']}]}, B1)
o = order(B1, 'broker_professional', 2999); check('order made with the server price', o['HTTP'] == 200 and o['checkout']['amount'] == 299900, o)
check('no secret in the answer', KEYSEC not in json.dumps(o))
o2 = order(B1, 'broker_professional', 2999); check('second click goes on with the same order', o2['checkout']['order_id'] == o['checkout']['order_id'])
p = pay(o); r = verify(B1, o, p, 'f' * 64)
check('wrong signature refused, no package', r['HTTP'] == 400 and 'package' not in items(BR)['brk1'], r)
check('someone else cannot use the payment', verify(broker('brk2'), o, p)['HTTP'] == 404)
r = verify(B1, o, p); v = r.get('payment', {}); acc = items(BR)['brk1']
check('success: paid + package for 6 months', v.get('status') == 'paid' and acc['package'] == 'broker_professional' and days(acc['packageExpiry']) == 180, (r, acc))
check('listings follow the package', days(items(PR)['bp1']['expiresAt']) == 180 and items(PR)['bp1']['listingPackage'] == 'broker_professional')
fy = datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(minutes=330); y = fy.year if fy.month > 3 else fy.year - 1; FY = '%02d-%02d' % (y % 100, (y + 1) % 100)
check('first bill number', v['invoice']['number'] == f'AUR/{FY}/00001', v)
a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]
check('CGST 9% + SGST 9% inside 2999', a['tax'] == {'taxable': 254152, 'cgst': 22874, 'sgst': 22874, 'igst': 0}, a['tax'])
h = req('GET', v['invoice']['url'][4:])['text']
check('bill has every field', all(t in h for t in ['TAX INVOICE', '27BPYPS4772R2ZA', 'Auricity Developers', 'Vinod A. Sonawane', 'Oasis Insignia', 'Ram Patil', 'CIDCO N-7', '998365', 'CGST 9%', 'SGST 9%', '₹2,541.52', '₹228.74', '₹2,999.00', '27-Maharashtra', 'Reverse charge', 'Broker Professional, 6 months (180 days)', p['payment']['id'], 'Two Thousand Nine Hundred Ninety Nine']), h[-1800:])

# --- repeats ---------------------------------------------------------------------
exp = acc['packageExpiry']
c1 = hook('payment.captured', p['payment'], 'evt_same'); c2 = hook('payment.captured', p['payment'], 'evt_same'); c3 = hook('order.paid', p['payment']); verify(B1, o, p)
check('repeat notices change nothing', c1[0] == c2[0] == c3[0] == 200 and b'repeat' in c2[1] and items(BR)['brk1']['packageExpiry'] == exp and len(req('GET', '/admin/backup', tok=AT)['onlinePayments']['invoices']) == 1)
check('webhook with a wrong signature refused', hook('payment.captured', p['payment'], secret='wrong-secret-123')[0] == 400)
check('webhook of an unknown order ignored', hook('payment.captured', {'id': 'pay_x', 'order_id': 'order_x', 'amount': 1, 'status': 'captured', 'currency': 'INR'})[0] == 200)

# --- renewal ------------------------------------------------------------------------
o = order(B1, 'broker_professional', 2999); verify(B1, o, pay(o)); check('renewal while running adds 6 months at the end', days(items(BR)['brk1']['packageExpiry']) == 360, items(BR)['brk1'])
b = items(BR)['brk1']; b['packageExpiry'] = iso(-10); req('PUT', '/store/' + BR, {'value': [b], 'knownIds': ['brk1']}, AT)
b = items(PR)['bp1']; b['expiresAt'] = iso(-10); req('PUT', '/store/' + PR, {'value': [b], 'knownIds': ['bp1']}, AT)
check('expired: listing hidden', 'bp1' not in {x['id'] for x in req('GET', '/store/' + PR)['value'] or []} and req('GET', '/store/' + PR)['value'] == [])
o = order(B1, 'broker_professional', 2999); verify(B1, o, pay(o))
check('expired renewal starts today and brings the listing back', days(items(BR)['brk1']['packageExpiry']) == 180 and [x['id'] for x in req('GET', '/store/' + PR)['value']] == ['bp1'])
o = order(B1, 'broker_enterprise', 5999); verify(B1, o, pay(o)); check('upgrade starts now', items(BR)['brk1']['package'] == 'broker_enterprise' and days(items(BR)['brk1']['packageExpiry']) == 365)
check('smaller package refused while the bigger one runs', order(B1, 'broker_professional', 2999)['HTTP'] == 409)

# --- webhook only, failure, wrong amount, manual capture, Razorpay down ------------------
B3 = broker('brk3'); o = order(B3, 'broker_professional', 2999); p = pay(o, status='failed'); hook('payment.failed', p['payment'])
a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]
check('failed payment: no package, no bill, reason kept', a['status'] == 'created' and a['invoice'] is None and a['lastError'] == 'Payment failed' and 'package' not in items(BR)['brk3'], a)
p = pay(o); hook('order.paid', p['payment']); check('next try on the same order works, browser closed (webhook only)', items(BR)['brk3'].get('package') == 'broker_professional')
stale = {'id': 'brk3', 'status': 'approved', 'personal': {'fullName': 'New Name', 'mobile': '9812345678', 'email': 'brk3@x.in'}}
req('PUT', '/store/' + BR, {'value': [stale], 'knownIds': ['brk3']}, AT); b = items(BR)['brk3']
check('an old admin tab does not undo a paid package', b['personal']['fullName'] == 'New Name' and b.get('package') == 'broker_professional' and days(b['packageExpiry']) == 180, b)
b['package'] = 'broker_free'; req('PUT', '/store/' + BR, {'value': [b], 'knownIds': ['brk3']}, AT); check('admin can still change it on purpose', items(BR)['brk3']['package'] == 'broker_free')
B4 = broker('brk4'); o = order(B4, 'broker_professional', 2999); p = pay(o, amount=100); hook('payment.captured', p['payment'])
a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]; check('wrong amount at Razorpay: held for review, no package, no bill', a['status'] == 'review' and not a['invoice'] and 'package' not in items(BR)['brk4'], a)
B5 = broker('brk5'); o = order(B5, 'broker_professional', 2999); p = pay(o, status='authorized'); r = verify(B5, o, p); check('money on hold is captured, then package', r['payment']['status'] == 'paid' and items(BR)['brk5']['package'] == 'broker_professional', r)
B6 = broker('brk6'); o = order(B6, 'broker_professional', 2999); p = pay(o); mock('/_down', {'down': True}); r = verify(B6, o, p)
check('Razorpay not reachable: waits, gives nothing yet', r['payment']['status'] == 'created' and r['payment']['confirming'] is True and 'package' not in items(BR)['brk6'], r)
check('and a new order is refused politely', order(broker('brk7'), 'broker_professional', 2999)['HTTP'] == 502)
mock('/_down', {'down': False}); r = req('GET', '/payments/mine', tok=B6); check('finished on the next look', r['value'][0]['status'] == 'paid' and items(BR)['brk6']['package'] == 'broker_professional', r)
p2 = pay(o); hook('payment.captured', p2['payment']); a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]
check('second payment on one order: noted for refund, one bill', a['extraPayments'] == [p2['payment']['id']] and days(items(BR)['brk6']['packageExpiry']) == 180, a)
hook('refund.processed', {**p['payment'], 'amount_refunded': 100000}); s1 = req('GET', '/payments/mine', tok=B6)['value'][0]; hook('refund.processed', {**p['payment'], 'amount_refunded': 299900}); s2 = req('GET', '/payments/mine', tok=B6)['value'][0]
check('refund made in Razorpay shows', s1['status'] == 'part_refunded' and s1['refunded'] == 1000 and s2['status'] == 'refunded', (s1, s2))

# --- owner ----------------------------------------------------------------------------
def user(i):
    r = req('POST', '/auth/user/register', {'record': {'id': i, 'name': i, 'phone': '97%08d' % (abs(hash(i)) % 10**8), 'email': i + '@u.in'}, 'password': 'Ghar2026x'}); return r['token']
U1, U2 = user('u1'), user('u2')
for i in ('op1', 'op2'): req('PUT', '/store/' + PR, {'value': [{'id': i, 'title': 'Flat ' + i, 'images': ['/uploads/a.jpg'], 'packageRef': 'x'}]}, U1)
check('visitor cannot fake a paid mark', 'packageRef' not in items(PR)['op1'])
check('only for your own listing', order(U2, 'owner_premium', 299, listingId='op1')['HTTP'] == 400)
old = items(PR)['op1']; o = order(U1, 'owner_premium', 299, listingId='op1'); r = verify(U1, o, pay(o)); v = items(PR)['op1']
check('owner premium on a listing waiting for approval', r['payment']['activation']['state'] == 'waiting_approval' and v['listingPackage'] == 'owner_premium' and 'expiresAt' not in v, (r, v))
old.update(approvalStatus='approved', published=True); req('PUT', '/store/' + PR, {'value': [old], 'knownIds': ['op1']}, AT); v = items(PR)['op1']
check('90 days start when the admin approves (even from an old tab)', v['listingPackage'] == 'owner_premium' and days(v['expiresAt']) == 90, v)
o = order(U1, 'owner_premium', 299, listingId='op1'); verify(U1, o, pay(o)); check('owner renewal: 180 days', days(items(PR)['op1']['expiresAt']) == 180)
o = order(U1, 'owner_premium', 299, listingId='op2'); req('DELETE', '/store/' + PR + '/op2', tok=U1); r = verify(U1, o, pay(o))
check('listing deleted meanwhile: money billed, left to the admin', r['payment']['status'] == 'paid' and r['payment']['invoice'] and r['payment']['activation']['state'] == 'needs_admin', r)

# --- customer details, other state ----------------------------------------------------------
req('PUT', '/store/' + PR, {'value': [{'id': 'op3', 'title': 'Flat 3', 'images': []}]}, U2)
bad = lambda **k: req('POST', '/payments/order', {'packageId': 'owner_premium', 'price': 299, 'listingId': 'op3', 'customer': {**C, **k}}, U2)['HTTP']
check('bill details are checked', [bad(name=''), bad(phone='123'), bad(email='x'), bad(address=''), bad(state='99'), bad(gstin='29ABCDE1234F1Z5')] == [400] * 6)
o = req('POST', '/payments/order', {'packageId': 'owner_premium', 'price': 299, 'listingId': 'op3', 'customer': {**C, 'name': '<script>alert(1)</script>', 'company': 'A & B', 'gstin': '29AAGCB7383J1Z4', 'state': '27'}}, U2)
r = verify(U2, o, pay(o)); a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]; h = req('GET', r['payment']['invoice']['url'][4:])['text']
check('other state (from the GSTIN): IGST 18%', a['tax'] == {'taxable': 25339, 'cgst': 0, 'sgst': 0, 'igst': 4561} and 'IGST 18%' in h and '29-Karnataka' in h and 'CGST' not in h, a['tax'])
check('customer text is escaped on the bill', '<script>' not in h and '&lt;script&gt;' in h and 'A &amp; B' in h)
check('bill link cannot be guessed', req('GET', '/payments/invoice/' + 'a' * 32)['HTTP'] == 404 and re.search(r'/invoice/[0-9a-f]{32}$', r['payment']['invoice']['url']))
check('own payments only', len(req('GET', '/payments/mine', tok=U2)['value']) == 1 and req('GET', '/payments/mine')['value'] == [])

# --- builder ----------------------------------------------------------------------------------
req('PUT', '/store/' + PJ, {'value': [{'id': 'pj%d' % i, 'name': 'Tower %d' % i, 'images': []} for i in range(1, 5)]}, AT)
check('builder: project name needed', order(U2, 'builder_silver', 6999)['HTTP'] == 400)
o = order(U2, 'builder_silver', 6999, projectName='Tower 1'); r = verify(U2, o, pay(o)); check('builder paid: waits for the project', r['payment']['activation']['state'] == 'needs_project', r)
check('too many projects refused', req('POST', f"/payments/{o['id']}/projects", {'projectIds': ['pj1', 'pj2', 'pj3']}, AT)['HTTP'] == 400)
r = req('POST', f"/payments/{o['id']}/projects", {'projectIds': ['pj1']}, AT); v = items(PJ)['pj1']; check('admin links the project: 180 days + featured', v['builderPackage'] == 'builder_silver' and days(v['packageExpiry']) == 180 and v['featured'], (r, v))
r = req('POST', f"/payments/{o['id']}/projects", {'projectIds': ['pj1', 'pj2']}, AT); check('second project gets the same end date', items(PJ)['pj2']['packageExpiry'] == v['packageExpiry'])
r = req('POST', f"/payments/{o['id']}/projects", {'projectIds': ['pj1', 'nope']}, AT); check('unknown project: nothing changes', r['HTTP'] == 400 and items(PJ)['pj2'].get('builderPackage') == 'builder_silver', r)
opt = req('GET', '/payments/options', tok=U2); check('checkout knows my projects and my bill details', len(opt['projects']) == 2 and opt['customer']['name'] == 'Ram Patil', opt)
check('Basic (1 project) cannot renew 2 projects', order(U2, 'builder_basic', 2999, renew=True)['HTTP'] == 409)
o = order(U2, 'builder_silver', 6999, renew=True); r = verify(U2, o, pay(o)); check('builder renewal: both to 360 days', days(items(PJ)['pj1']['packageExpiry']) == 360 and days(items(PJ)['pj2']['packageExpiry']) == 360 and r['payment']['activation']['state'] == 'active', r)

# --- brokers who bought at the earlier 1-year rate --------------------------------------------------------------
OLD = broker('old1'); old = iso(300); req('PUT', '/store/' + BR, {'value': [{**items(BR)['old1'], 'package': 'broker_professional', 'packageExpiry': old}]}, AT)
check('a broker from the 1-year rate keeps the end date', items(BR)['old1']['packageExpiry'] == old and req('PUT', '/store/' + BR, {'value': [{**items(BR)['old1'], 'reviewerNotes': 'x'}]}, AT)['HTTP'] == 200 and items(BR)['old1']['packageExpiry'] == old)
o = order(OLD, 'broker_professional', 2999); verify(OLD, o, pay(o)); check('and the renewal adds 6 months after it', days(items(BR)['old1']['packageExpiry']) == 480, items(BR)['old1'])

# --- many at once -----------------------------------------------------------------------------------
toks = [broker('par%d' % i) for i in range(10)]; os_ = [order(t, 'broker_professional', 2999) for t in toks]; ps = [pay(o) for o in os_]
with ThreadPoolExecutor(12) as ex: res = list(ex.map(lambda k: verify(toks[k // 3], os_[k // 3], ps[k // 3])['HTTP'] if k % 3 == 0 else hook(['payment.captured', 'order.paid'][k % 3 - 1], ps[k // 3]['payment'])[0], range(30)))
inv = req('GET', '/admin/backup', tok=AT)['onlinePayments']['invoices']; nums = sorted(int(i['number'].split('/')[-1]) for i in inv)
paid = [x for x in req('GET', '/payments', tok=AT)['value'] if x['status'] in ('paid', 'refunded')]
check('30 notices at once for 10 payments: all answered', all(c == 200 for c in res), res)
check('bill numbers without gap or repeat, one per payment', nums == list(range(1, len(nums) + 1)) and len(paid) == len(nums), (nums, len(paid)))
check('each package only once', all(days(items(BR)['par%d' % i]['packageExpiry']) == 180 for i in range(10)))

# --- test keys have their own bill series ---------------------------------------------------------------
B8 = broker('brk8'); check('test mode: visitor cannot pay', order(B8, 'broker_professional', 2999, TEST)['HTTP'] == 403)
o = order(B8 + ',' + AT, 'broker_professional', 2999, TEST); r = verify(B8 + ',' + AT, o, pay(o), base=TEST); h = req('GET', r['payment']['invoice']['url'][4:])['text']
check('test payment: TEST number and mark on the bill', r['payment']['invoice']['number'] == f'TEST/{FY}/00001' and 'ye asli bill nahi hai' in h, r)

# --- connector, sample bill, switching off --------------------------------------------------------------------
def tool(name, args): return json.loads(raw(f'{LIVE}/api/mcp/{MCP}', 'POST', json.dumps({'jsonrpc': '2.0', 'id': 1, 'method': 'tools/call', 'params': {'name': name, 'arguments': args}}).encode(), {'content-type': 'application/json'})[1])['result']['content'][0]['text']
t = tool('list_payments', {'search': 'brk', 'limit': 5}); check('connector lists payments', 'on (live mode)' in t and 'bill_link' in tool('list_payments', {'limit': 2}), t)
check('connector cannot switch payments on or off', "not a field" in tool('update_package', {'package_id': 'owner_premium', 'changes': {'paymentsEnabled': True}}))
check('sample bill for the admin', 'SAMPLE' in req('GET', '/payments/sample-invoice', tok=AT)['text'] and req('GET', '/payments/sample-invoice')['HTTP'] == 403)
o = order(B8, 'broker_enterprise', 5999); p = pay(o); req('PUT', '/payments/settings', {'enabled': False}, AT)
check('switched off: no new orders', order(B4, 'broker_professional', 2999)['HTTP'] == 403 and req('GET', '/packages')['value']['paymentsEnabled'] is False)
hook('payment.captured', p['payment']); check('a payment already made still gets its package and bill', items(BR)['brk8']['package'] == 'broker_enterprise')
check('settings never show keys', KEYSEC not in json.dumps(req('GET', '/payments', tok=AT)) and HOOK not in json.dumps(req('GET', '/payments', tok=AT)))
print(f'passed: {ok[0]}  failed: {ok[1]}'); sys.exit(1 if ok[1] else 0)
