# A stand-in for Razorpay's API, only for local tests (scripts/payments-test.sh).
# POST /_pay {"order_id", "status", "amount"?, "method"?} plays the customer paying in the checkout window.
import json, sys, threading, hmac, hashlib, itertools, base64
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
orders, payments, n, lock = {}, {}, itertools.count(1), threading.Lock()
state = {'down': False}
SECRET = sys.argv[2] if len(sys.argv) > 2 else 'mocksecret'
class H(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def out(self, code, d):
        b = json.dumps(d).encode(); self.send_response(code); self.send_header('content-type', 'application/json')
        self.send_header('access-control-allow-origin', '*'); self.send_header('access-control-allow-headers', '*'); self.send_header('content-length', str(len(b))); self.end_headers(); self.wfile.write(b)
    def body(self): return json.loads(self.rfile.read(int(self.headers.get('content-length') or 0)) or b'{}')
    def key_ok(self):
        a = (self.headers.get('authorization') or '').split(' ')
        return a[0] == 'Basic' and base64.b64decode(a[-1]).decode().split(':', 1)[1:] == [SECRET]
    def do_OPTIONS(self): self.out(200, {})
    def do_POST(self):
        d = self.body(); p = self.path.split('/')[1:]
        if p[0] == '_down': state['down'] = d.get('down', True); return self.out(200, state)
        if p[0] == '_pay':
            o = orders[d['order_id']]; pid = 'pay_M%012d' % next(n)
            payments[pid] = {'id': pid, 'entity': 'payment', 'order_id': d['order_id'], 'amount': d.get('amount', o['amount']), 'currency': d.get('currency', 'INR'), 'status': d.get('status', 'captured'),
              'method': d.get('method', 'upi'), 'amount_refunded': 0, 'error_description': 'Payment failed' if d.get('status') == 'failed' else None}
            return self.out(200, {'payment': payments[pid], 'signature': hmac.new(SECRET.encode(), (d['order_id'] + '|' + pid).encode(), hashlib.sha256).hexdigest()})
        if state['down']: return self.out(503, {'error': {'description': 'down'}})
        if not self.key_ok(): return self.out(401, {'error': {'description': 'Authentication failed'}})
        if p == ['orders']:
            oid = 'order_M%012d' % next(n); orders[oid] = {'id': oid, 'entity': 'order', 'status': 'created', **d}; return self.out(200, orders[oid])
        if len(p) == 3 and p[0] == 'payments' and p[2] == 'capture':
            with lock:
                x = payments[p[1]]
                if x['status'] != 'authorized': return self.out(400, {'error': {'description': 'This payment has already been captured'}})
                x['status'] = 'captured'; return self.out(200, x)
        self.out(404, {})
    def do_GET(self):
        p = self.path.split('/')[1:]
        if state['down']: return self.out(503, {'error': {'description': 'down'}})
        if not self.key_ok(): return self.out(401, {'error': {'description': 'Authentication failed'}})
        if p == ['orders?count=1']: return self.out(200, {'entity': 'collection', 'items': []})
        if len(p) == 3 and p[0] == 'orders': return self.out(200, {'entity': 'collection', 'items': [x for x in payments.values() if x['order_id'] == p[1]]})
        if len(p) == 2 and p[0] == 'payments': return self.out(200, payments[p[1]])
        self.out(404, {})
ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
