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
def T(price, rate=18, same=True):   # GST on top, in rupees
    b = price * 100; r = round(rate * 100); return (b + (2 * ((b * r + 10000) // 20000) if same else (b * r + 5000) // 10000)) / 100
def order(tok, pk, price, base=LIVE, **k): return req('POST', '/payments/order', {'packageId': pk, 'price': price, 'total': T(price), 'customer': C, **k}, tok, base)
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
o = order(B1, 'broker_professional', 2999); check('order made with the server price', o['HTTP'] == 200 and o['checkout']['amount'] == 353882, o)
check('GST rate on the public price list', req('GET', '/packages')['value']['gstRate'] == 18)
r = req('POST', '/payments/order', {'packageId': 'broker_professional', 'price': 2999, 'customer': C}, B1)
check('a page from before GST came on top is refused, with the new total', r['HTTP'] == 409 and r['total'] == 3538.82 and '18% GST' in r['error'] and '3,538.82' in r['error'], r)
check('total without GST refused', req('POST', '/payments/order', {'packageId': 'broker_professional', 'price': 2999, 'total': 2999, 'customer': C}, B1)['HTTP'] == 409)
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
check('CGST 9% + SGST 9% on top of 2999', a['tax'] == {'taxable': 299900, 'cgst': 26991, 'sgst': 26991, 'igst': 0} and a['amount'] == 3538.82, a['tax'])
h = req('GET', v['invoice']['url'][4:])['text']
check('bill has every field', all(t in h for t in ['TAX INVOICE', '27BPYPS4772R2ZA', 'Auricity Developers', 'Vinod A. Sonawane', 'Oasis Insignia', 'Ram Patil', 'CIDCO N-7', '998365', 'CGST 9%', 'SGST 9%', '₹2,999.00', '₹269.91', '₹3,538.82', '27-Maharashtra', 'Reverse charge', 'Broker Professional, 6 months (180 days)', p['payment']['id'], 'Three Thousand Five Hundred Thirty Eight and Eighty Two Paise']), h[-1800:])

check('bill carries the logo inside the page and prints as A4', 'src="data:image/png;base64,iVBOR' in h and '@page{size:A4' in h and 'src="/' not in h)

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
hook('refund.processed', {**p['payment'], 'amount_refunded': 100000}); s1 = req('GET', '/payments/mine', tok=B6)['value'][0]; hook('refund.processed', {**p['payment'], 'amount_refunded': 353882}); s2 = req('GET', '/payments/mine', tok=B6)['value'][0]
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
bad = lambda **k: req('POST', '/payments/order', {'packageId': 'owner_premium', 'price': 299, 'total': 352.82, 'listingId': 'op3', 'customer': {**C, **k}}, U2)['HTTP']
check('bill details are checked', [bad(name=''), bad(phone='123'), bad(email='x'), bad(address=''), bad(state='99'), bad(gstin='29ABCDE1234F1Z5')] == [400] * 6)
o = req('POST', '/payments/order', {'packageId': 'owner_premium', 'price': 299, 'total': 352.82, 'listingId': 'op3', 'customer': {**C, 'name': '<script>alert(1)</script>', 'company': 'A & B', 'gstin': '29AAGCB7383J1Z4', 'state': '27'}}, U2)
r = verify(U2, o, pay(o)); a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]; h = req('GET', r['payment']['invoice']['url'][4:])['text']
check('other state (from the GSTIN): IGST 18%', a['tax'] == {'taxable': 29900, 'cgst': 0, 'sgst': 0, 'igst': 5382} and 'IGST 18%' in h and '29-Karnataka' in h and 'CGST' not in h, a['tax'])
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

# --- Admin → Packages & Price: prices, new packages, off sale ------------------------------------------------
adm = lambda: {x['id']: x for g in ('owner', 'broker', 'builder') for x in req('GET', '/packages/admin', tok=AT)['value'][g]}
pub = lambda tok=None: {x['id']: x for g in ('owner', 'broker', 'builder') for x in req('GET', '/packages', tok=tok)['value'][g]}
put = lambda *c, **k: req('PUT', '/packages', {'changes': list(c), **k}, AT)
UP = req('POST', '/auth/user/register', {'record': {'id': 'upk', 'name': 'Pkg Owner', 'email': 'upk@x.in', 'phone': '9700000077'}, 'password': 'Ghar2026x'})['token']
B9 = broker('brk9')
check('packages: only the admin can read the list, change, add or delete', all(req(m, u, b, t)['HTTP'] == 403 for t in (None, UP, B9) for m, u, b in
  (('GET', '/packages/admin', None), ('PUT', '/packages', {'changes': [{'id': 'broker_professional', 'price': 1}]}), ('POST', '/packages', {'group': 'broker', 'package': {'name': 'X1', 'price': 1, 'days': 1}}), ('DELETE', '/packages/broker_professional', None)))
  and pub()['broker_professional']['price'] == 2999)
before = pub()
bad = [({'price': 0}, 'Price'), ({'price': -5}, 'Price'), ({'price': 'abc'}, 'Price'), ({'price': 99.5}, 'Price'), ({'price': 600000}, 'Price'), ({'days': 0}, 'Validity'), ({'days': 5000}, 'Validity'), ({'images': 0}, 'Photos'),
       ({'name': ' '}, 'naam'), ({'name': 'enterprise'}, 'pehle se'), ({'video': 'yes'}, 'video'), ({'points': 'x'}, 'points'), ({'nope': 1}, 'not a field')]
res = [put({'id': 'broker_professional', **c}) for c, _ in bad]
check('packages: wrong values refused with the reason', all(r['HTTP'] == 400 and w in r['error'] for r, (_, w) in zip(res, bad)), [(r['HTTP'], r.get('error')) for r in res])
check('packages: one wrong value saves nothing at all', put({'id': 'broker_professional', 'price': 3999}, {'id': 'broker_enterprise', 'days': 0})['HTTP'] == 400 and pub() == before)
check('packages: Free stays free and visible', put({'id': 'broker_free', 'price': 10})['HTTP'] == 400 and put({'id': 'owner_free', 'hidden': True})['HTTP'] == 400 and put({'id': 'nobody_x', 'price': 5})['HTTP'] == 400)

# price and validity: page, checkout, bill, people who already have it
o = order(B9, 'broker_professional', 2999, days=180); r = verify(B9, o, pay(o)); old = items(BR)['brk9']['packageExpiry']
B10 = broker('brk10'); oo = order(B10, 'broker_professional', 2999)   # window open while the admin changes the price
r = put({'id': 'broker_professional', 'price': 3499, 'days': 365})
check('new price and validity on the public list, the rest untouched', r['HTTP'] == 200 and (pub()['broker_professional']['price'], pub()['broker_professional']['days'], pub()['broker_professional']['listings']) == (3499, 365, 10) and {k: v for k, v in pub().items() if k != 'broker_professional'} == {k: v for k, v in before.items() if k != 'broker_professional'}, r)
check('who has it keeps the date', items(BR)['brk9']['packageExpiry'] == old and days(old) == 180)
r = verify(B10, oo, pay(oo)); check('paid at the old price just before: gets what was shown', r['payment']['amount'] == 3538.82 and days(items(BR)['brk10']['packageExpiry']) == 180, r)
B11 = broker('brk11'); check('old price or old validity in the browser refused', order(B11, 'broker_professional', 2999)['HTTP'] == 409 and '1 year' in order(B11, 'broker_professional', 3499, days=180).get('error', ''))
o = order(B11, 'broker_professional', 3499, days=365); r = verify(B11, o, pay(o)); h = req('GET', r['payment']['invoice']['url'][4:])['text']
check('checkout and GST bill use the new price and validity', o['checkout']['amount'] == 412882 and days(items(BR)['brk11']['packageExpiry']) == 365 and '₹3,499.00' in h and '₹4,128.82' in h and 'Broker Professional, 1 year (365 days)' in h, r)

# a completely new package, all the way through
r = req('POST', '/packages', {'group': 'broker', 'package': {'name': 'Gold <b>', 'price': '4499', 'days': 270, 'listings': 15, 'images': 12, 'featured': 3, 'video': True, 'profile': 'Gold profile', 'tag': 'Best value', 'points': ['Priority support', ' ', 'Photo shoot'], 'evil': 1} }, AT)
check('new package: unknown field refused', r['HTTP'] == 400)
r = req('POST', '/packages', {'group': 'broker', 'package': {'name': 'Gold & Co', 'price': '4499', 'days': 270, 'listings': 3, 'images': 12, 'featured': 1, 'video': True, 'profile': 'Gold profile', 'tag': 'Best value', 'points': ['Priority support', ' ', 'Photo shoot']}}, AT); G = r.get('id', '')
check('new package: saved and public', r['HTTP'] == 200 and re.fullmatch('broker_c[0-9a-f]{10}', G) and pub()[G]['points'] == ['Priority support', 'Photo shoot'] and pub()[G]['price'] == 4499 and adm()[G]['canDelete'] is True, r)
check('new package: same name or missing price refused', req('POST', '/packages', {'group': 'broker', 'package': {'name': 'gold & co', 'price': 5, 'days': 30}}, AT)['HTTP'] == 400 and req('POST', '/packages', {'group': 'broker', 'package': {'name': 'Silver', 'days': 30}}, AT)['HTTP'] == 400)
B12 = broker('brk12'); img = lambda n: ['/uploads/a%d.jpg' % i for i in range(n)]
o = order(B12, G, 4499, days=270); r = verify(B12, o, pay(o)); h = req('GET', r['payment']['invoice']['url'][4:])['text']
check('new package: bought, active, on the bill', r['payment']['status'] == 'paid' and items(BR)['brk12']['package'] == G and days(items(BR)['brk12']['packageExpiry']) == 270 and 'Broker Gold &amp; Co, 9 months (270 days)' in h, (r, h[-900:]))
post = lambda i, n, tok=B12, **k: req('PUT', '/store/' + PR, {'value': [{'id': i, 'title': i, 'images': img(n), **k}]}, tok)
check('new package: its limits count', post('g1', 12, featured=True, videoUrl='https://youtu.be/x').get('saved') == 1 and post('g2', 13)['HTTP'] == 403 and post('g2', 2).get('saved') == 1 and items(PR)['g1']['featured'] is True and 'videoUrl' in items(PR)['g1'])
check('dashboard gets the own package', req('GET', '/packages', tok=B12)['value']['mine']['broker']['name'] == 'Gold & Co')

# lower limits later: who has it keeps the old ones, new buyers get the new ones
r = put({'id': G, 'listings': 2, 'images': 4, 'video': False}); mine = req('GET', '/packages', tok=B12)['value']['mine']['broker']
check('lower limits: the holder keeps the old ones', (mine['listings'], mine['images'], mine['video']) == (3, 12, True) and post('g3', 11).get('saved') == 1 and post('g4', 1)['HTTP'] == 403, (r, mine))
check('lower limits: editing does not cut photos or video', post('g1', 12, videoUrl='https://youtu.be/x').get('HTTP') == 200 and len(items(PR)['g1']['images']) == 12 and 'videoUrl' in items(PR)['g1'], items(PR)['g1'])
B13 = broker('brk13'); o = order(B13, G, 4499); verify(B13, o, pay(o)); mine = req('GET', '/packages', tok=B13)['value']['mine']['broker']
check('lower limits: a new buyer gets the new ones', (mine['listings'], mine['images'], mine['video']) == (2, 4, False) and post('h1', 5, B13)['HTTP'] == 403, mine)
put({'id': G, 'listings': 20}); check('higher limits: everybody gets them', req('GET', '/packages', tok=B12)['value']['mine']['broker']['listings'] == 20 and req('GET', '/packages', tok=B13)['value']['mine']['broker']['listings'] == 20)
B14 = broker('brk14'); oo = order(B14, G, 4499); put({'id': G, 'listings': 1}); verify(B14, oo, pay(oo))
check('limits lowered between order and payment: gets what was paid for', req('GET', '/packages', tok=B14)['value']['mine']['broker']['listings'] == 20)

# off sale
oo = order(B11, G, 4499); r = put({'id': G, 'hidden': True}); a = adm()[G]
check('off sale: gone for visitors, still there for the admin', G not in pub() and G not in pub(B12) and a['hidden'] is True and a['holders'] == 3 and a['canDelete'] is False and req('GET', '/store/auricity_packages').get('value') in (None, {}), (r, a))
check('off sale: cannot be bought, the holder keeps it', order(B12, G, 4499)['HTTP'] == 409 and req('GET', '/packages', tok=B12)['value']['mine']['broker']['id'] == G and post('g3', 3).get('HTTP') == 200)
check('off sale: a payment window that was already open still works', verify(B11, oo, pay(oo))['payment']['status'] == 'paid' and items(BR)['brk11']['package'] == G)
check('a package somebody has cannot be deleted, a built-in one neither', req('DELETE', '/packages/' + G, tok=AT)['HTTP'] == 400 and req('DELETE', '/packages/broker_enterprise', tok=AT)['HTTP'] == 409 and G in adm())
r = req('POST', '/packages', {'group': 'builder', 'package': {'name': 'Test', 'price': 100, 'days': 30, 'projects': 2}}, AT)
check('an unused new package can be deleted', req('DELETE', '/packages/' + r['id'], tok=AT)['HTTP'] == 200 and r['id'] not in adm() and req('DELETE', '/packages/' + r['id'], tok=AT)['HTTP'] == 404)

# order of the packages, Free stays the fallback
r = put(order={'broker': ['broker_enterprise', 'broker_professional', 'broker_free', 'made_up']})
check('order: saved, new ones at the end', [x['id'] for x in r['value']['broker']] == ['broker_enterprise', 'broker_professional', 'broker_free', G], r['value']['broker'])
B15 = broker('brk15'); check('order: a broker without a package still has Free', req('GET', '/packages', tok=B15)['value']['mine']['broker']['id'] == 'broker_free' and post('f1', 6, B15)['HTTP'] == 403)

# owner package with the badge, builder package
r = req('POST', '/packages', {'group': 'owner', 'package': {'name': 'Super', 'price': 499, 'days': 120, 'images': 20, 'video': True, 'premiumBadge': True}}, AT); S = r['id']
req('PUT', '/store/' + PR, {'value': [{'id': 'pk1', 'title': 'PK1', 'images': img(2)}]}, UP); a = items(PR)['pk1']; req('PUT', '/store/' + PR, {'value': [{**a, 'approvalStatus': 'approved', 'published': True}], 'allIds': list(items(PR))}, AT)
o = order(UP, S, 499, listingId='pk1'); r = verify(UP, o, pay(o)); a = items(PR)['pk1']
check('new owner package: active on the listing, more photos, badge', a['listingPackage'] == S and days(a['expiresAt']) == 120 and S in req('GET', '/packages')['value']['badge']['packages'] and post('pk1', 18, UP, videoUrl='https://youtu.be/y')['HTTP'] == 200 and len(items(PR)['pk1']['images']) == 18, (r, a))
put({'id': S, 'images': 5, 'premiumBadge': False, 'hidden': True}); v = req('GET', '/packages')['value']
check('owner limits lowered: listing keeps photos and badge', S not in v['badge']['packages'] and v['badge']['listings'] == ['pk1'] and post('pk1', 19, UP)['HTTP'] == 200 and len(items(PR)['pk1']['images']) == 19 and req('GET', '/packages', tok=UP)['value']['mine']['owner'][0]['name'] == 'Super', v['badge'])
r = req('POST', '/packages', {'group': 'builder', 'package': {'name': 'Mega', 'price': 49999, 'days': 730, 'projects': 8, 'images': 30, 'featured': True}}, AT); M = r['id']
o = order(UP, M, 49999, projectName='Mega Tower'); r = verify(UP, o, pay(o)); req('PUT', '/store/' + PJ, {'value': [*items(PJ).values(), {'id': 'mt1', 'name': 'Mega Tower'}]}, AT)
r = req('POST', '/payments/' + o['id'] + '/projects', {'projectIds': ['mt1']}, AT); a = items(PJ)['mt1']
check('new builder package: linked to the project', a['builderPackage'] == M and days(a['packageExpiry']) == 730 and a['featured'] is True, (r, a))
check('note for closed payments: changed, not empty', put(paymentNote='Phone karein')['value']['paymentNote'] == 'Phone karein' and req('GET', '/packages')['value']['paymentNote'] == 'Phone karein' and put(paymentNote=' ')['HTTP'] == 400)
req('POST', '/admin/reset-content', {}, AT); check('content reset leaves the price list alone', pub()['broker_professional']['price'] == 3499)

# --- connector, sample bill, switching off --------------------------------------------------------------------
def tool(name, args): return json.loads(raw(f'{LIVE}/api/mcp/{MCP}', 'POST', json.dumps({'jsonrpc': '2.0', 'id': 1, 'method': 'tools/call', 'params': {'name': name, 'arguments': args}}).encode(), {'content-type': 'application/json'})[1])['result']['content'][0]['text']
t = tool('list_payments', {'search': 'brk', 'limit': 5}); check('connector lists payments', 'on (live mode)' in t and 'bill_link' in tool('list_payments', {'limit': 2}), t)
check('connector cannot switch payments on or off', "not a field" in tool('update_package', {'package_id': 'owner_premium', 'changes': {'paymentsEnabled': True}}))
t = tool('list_packages', {}); check('connector: sees new packages', 'Gold & Co' in t and '"Mega"' in t.replace('\\"', '"'), t[:400])
t = tool('create_package', {'group': 'broker', 'name': 'Diamond', 'price': 9999, 'days': 365, 'limits': {'listings': 50}}); D = next(k for k, x in adm().items() if x['name'] == 'Diamond')
check('connector: adds and changes a package', pub()[D]['listings'] == 50 and 'updated' in tool('update_package', {'package_id': D, 'changes': {'price': 8999, 'hidden': False}}) and pub()[D]['price'] == 8999, t)
check('connector: gives it to a broker', 'is now on Diamond' in tool('set_broker_package', {'broker_id': 'brk15', 'package': D}) and items(BR)['brk15']['package'] == D)
log = json.loads(raw(f'{LIVE}/api/mcp/{MCP}', 'POST', json.dumps({'jsonrpc': '2.0', 'id': 1, 'method': 'tools/call', 'params': {'name': 'get_activity_log', 'arguments': {}}}).encode(), {'content-type': 'application/json'})[1])['result']['content'][0]['text']
aid = next((x['activity_id'] for x in json.loads(log) if x['tool'] == 'create_package'), 0)
check('connector: undo cannot remove a package somebody has', aid and "can't be undone" in tool('undo_change', {'activity_id': aid, 'confirm': True}) and D in adm(), log[:600])
check('connector: wrong price refused', 'Price' in tool('update_package', {'package_id': D, 'changes': {'price': -1}}) and pub()[D]['price'] == 8999)
check('connector: package choices are the current ones', D in raw(f'{LIVE}/api/mcp/{MCP}', 'POST', json.dumps({'jsonrpc': '2.0', 'id': 1, 'method': 'tools/list'}).encode(), {'content-type': 'application/json'})[1].decode())
h = req('GET', '/payments/sample-invoice', tok=AT)['text']; sp = [x for x in req('GET', '/packages')['value']['broker'] if x['price'] > 0][0]['price']
check('sample bill: listed price is the taxable value', re.search(r'Taxable value</td><td>₹%s\.00<' % format(sp, ','), h) is not None, sp)
# The tax rate changes while a payment window is open: the bill keeps what was charged.
Bx = broker('brkx'); o = order(Bx, 'broker_enterprise', 5999); p = pay(o); req('PUT', '/payments/settings', {'gstRate': 5}, AT)
r = verify(Bx, o, p); a = {x['id']: x for x in req('GET', '/payments', tok=AT)['value']}[o['id']]; h = req('GET', r['payment']['invoice']['url'][4:])['text']
check('rate changed meanwhile: bill as charged', a['tax'] == {'taxable': 599900, 'cgst': 53991, 'sgst': 53991, 'igst': 0} and 'CGST 9%' in h and '₹7,078.82' in h, a['tax'])
By = broker('brky'); b = lambda st, tot: req('POST', '/payments/order', {'packageId': 'broker_enterprise', 'price': 5999, 'total': tot, 'customer': {**C, 'state': st}}, By)
check('5%: half paise are rounded, both states add up', b('27', T(5999, 5))['checkout']['amount'] == 599900 + 2 * 14998 and b('29', T(5999, 5, False))['checkout']['amount'] == 599900 + 29995 and b('29', T(5999, 5))['HTTP'] == 409)
req('PUT', '/payments/settings', {'gstRate': 18}, AT)
check('sample bill for the admin', 'SAMPLE' in req('GET', '/payments/sample-invoice', tok=AT)['text'] and req('GET', '/payments/sample-invoice')['HTTP'] == 403)
o = order(B8, 'broker_enterprise', 5999); p = pay(o); req('PUT', '/payments/settings', {'enabled': False}, AT)
check('switched off: no new orders', order(B4, 'broker_professional', 2999)['HTTP'] == 403 and req('GET', '/packages')['value']['paymentsEnabled'] is False)
hook('payment.captured', p['payment']); check('a payment already made still gets its package and bill', items(BR)['brk8']['package'] == 'broker_enterprise')
check('settings never show keys', KEYSEC not in json.dumps(req('GET', '/payments', tok=AT)) and HOOK not in json.dumps(req('GET', '/payments', tok=AT)))
print(f'passed: {ok[0]}  failed: {ok[1]}'); sys.exit(1 if ok[1] else 0)
