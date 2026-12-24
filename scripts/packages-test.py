# Package limit tests. Run against a server with a FRESH database:
#   python3 scripts/packages-test.py http://127.0.0.1:8080 <ADMIN_PIN>
import json, urllib.request, urllib.error
import sys
B=(sys.argv[1] if len(sys.argv)>1 else 'http://127.0.0.1:8080').rstrip('/')+'/api'
PIN=sys.argv[2] if len(sys.argv)>2 else '123456'
def req(method, path, body=None, tok=None):
    h={'content-type':'application/json'}
    if tok: h['x-auricity-auth']=tok
    r=urllib.request.Request(B+path, method=method, data=json.dumps(body).encode() if body is not None else None, headers=h)
    try: return json.load(urllib.request.urlopen(r))
    except urllib.error.HTTPError as e: return {'HTTP':e.code, **json.loads(e.read() or b'{}')}
ok=[0,0]
def check(name, cond, info=''):
    ok[0 if cond else 1]+=1
    print(('PASS ' if cond else 'FAIL ')+name+('' if cond else '  '+str(info)[:300]))
AT=req('POST','/auth/admin/login',{'pin':PIN})['token']
pk=req('GET','/packages')['value']
check('packages endpoint', [p['price'] for p in pk['builder']]==[0,2999,6999,14999,24999] and pk['paymentsEnabled'] is False, pk)
# broker
req('POST','/auth/broker/register',{'record':{'id':'brk','personal':{'fullName':'Ram','mobile':'9811111111','email':'ram@x.in'}},'password':'Broker2026'})
req('PUT','/store/auricity_broker_applications_v1',{'value':[{'id':'brk','status':'approved','personal':{'fullName':'Ram','mobile':'9811111111','email':'ram@x.in'}}],'knownIds':['brk']},AT)
BT=req('POST','/auth/broker/login',{'login':'ram@x.in','password':'Broker2026'})['token']
img=lambda n:['/uploads/a%d.jpg'%i for i in range(n)]
r=req('PUT','/store/auricity_properties',{'value':[{'id':'bp1','title':'B1','images':img(6)}]},BT); check('broker free 6 photos refused', r.get('HTTP')==403 and '5 photos' in r.get('error',''), r)
r=req('PUT','/store/auricity_properties',{'value':[{'id':'bp1','title':'B1','images':img(5),'featured':True,'videoUrl':'https://youtu.be/x'}]},BT); check('broker listing 1', r.get('saved')==1, r)
r=req('PUT','/store/auricity_properties',{'value':[{'id':'bp2','title':'B2','images':img(2)}]},BT); check('broker listing 2', r.get('saved')==1, r)
r=req('PUT','/store/auricity_properties',{'value':[{'id':'bp3','title':'B3','images':img(2)}]},BT); check('broker 3rd refused (free=2)', r.get('HTTP')==403 and '2 active' in r.get('error',''), r)
props={p['id']:p for p in req('GET','/store/auricity_properties',tok=AT)['value']}
b1=props['bp1']; check('free broker: featured off, video removed, package+expiry set', b1['featured'] is False and 'videoUrl' not in b1 and b1['listingPackage']=='broker_free' and b1.get('expiresAt'), b1)
# self upgrade blocked
req('PUT','/store/auricity_broker_applications_v1',{'value':[{'id':'brk','package':'broker_enterprise','personal':{'fullName':'Ram','mobile':'9811111111'}}]},BT)
acc=[a for a in req('GET','/store/auricity_broker_applications_v1',tok=AT)['value'] if a['id']=='brk'][0]
check('broker cannot give himself a package', 'package' not in acc, acc)
# admin gives professional
acc['package']='broker_professional'
r=req('PUT','/store/auricity_broker_applications_v1',{'value':[acc],'knownIds':['brk']},AT); check('admin sets package', r.get('saved')==1, r)
acc=[a for a in req('GET','/store/auricity_broker_applications_v1',tok=AT)['value'] if a['id']=='brk'][0]
check('package expiry filled (1 year)', acc.get('packageExpiry','')[:4]=='2027', acc)
props={p['id']:p for p in req('GET','/store/auricity_properties',tok=AT)['value']}
check('listings synced to professional', props['bp1']['listingPackage']=='broker_professional' and props['bp1']['expiresAt']==acc['packageExpiry'], props['bp1'])
r=req('PUT','/store/auricity_properties',{'value':[{'id':'bp3','title':'B3','images':img(10),'featured':True}]},BT); check('pro: 3rd listing with 10 photos ok', r.get('saved')==1, r)
props={p['id']:p for p in req('GET','/store/auricity_properties',tok=AT)['value']}
check('pro: featured kept (quota 2)', props['bp3']['featured'] is True, props['bp3'])
# owner
UT=req('POST','/auth/user/register',{'record':{'id':'u1','name':'Owner','email':'o@x.in','phone':'9700000000'},'password':'Ghar2026x'})['token']
r=req('PUT','/store/auricity_properties',{'value':[{'id':'op1','title':'O1','images':img(6)}]},UT); check('owner 6 photos refused', r.get('HTTP')==403, r)
r=req('PUT','/store/auricity_properties',{'value':[{'id':'op1','title':'O1','images':img(3),'listingPackage':'owner_premium','expiresAt':'2099-01-01T00:00:00Z'}]},UT); check('owner listing saved', r.get('saved')==1, r)
o=[p for p in req('GET','/store/auricity_properties',tok=AT)['value'] if p['id']=='op1'][0]
check('owner forced to free, no expiry until approval', o['listingPackage']=='owner_free' and 'expiresAt' not in o and o['approvalStatus']=='pending', o)
o2=dict(o, approvalStatus='approved', published=True)
req('PUT','/store/auricity_properties',{'value':[o2],'allIds':[p['id'] for p in req('GET','/store/auricity_properties',tok=AT)['value']]},AT)
o=[p for p in req('GET','/store/auricity_properties',tok=AT)['value'] if p['id']=='op1'][0]
check('approval starts 30 days', o.get('expiresAt','')[:10]>='2027-01-2', o)
check('public sees approved owner listing', any(p['id']=='op1' for p in req('GET','/store/auricity_properties')['value']))
o3=dict(o, expiresAt='2020-01-01T00:00:00.000Z')
req('PUT','/store/auricity_properties',{'value':[o3],'allIds':[p['id'] for p in req('GET','/store/auricity_properties',tok=AT)['value']]},AT)
check('expired listing hidden from public', not any(p['id']=='op1' for p in req('GET','/store/auricity_properties')['value']))
check('expired listing still visible to its owner', any(p['id']=='op1' for p in req('GET','/store/auricity_properties',tok=UT)['value']))
o4=dict(o3, listingPackage='owner_premium')
req('PUT','/store/auricity_properties',{'value':[o4],'allIds':[p['id'] for p in req('GET','/store/auricity_properties',tok=AT)['value']]},AT)
o=[p for p in req('GET','/store/auricity_properties',tok=AT)['value'] if p['id']=='op1'][0]
check('admin upgrade to premium gives 90 days', o['listingPackage']=='owner_premium' and o['expiresAt'][:7]>='2027-03', o)
# owner edit: images trimmed to package cap (premium 10)
o5=dict(o, images=img(12), title='O1 edited')
req('PUT','/store/auricity_properties',{'value':[o5]},UT)
o=[p for p in req('GET','/store/auricity_properties',tok=AT)['value'] if p['id']=='op1'][0]
check('owner edit keeps package, trims photos to 10', len(o['images'])==10 and o['listingPackage']=='owner_premium' and o['title']=='O1 edited', o)
# builder project expiry
req('PUT','/store/auricity_projects',{'value':[{'id':'pj1','name':'P1','builderPackage':'builder_silver','packageExpiry':'2020-01-01T00:00:00Z'},{'id':'pj2','name':'P2'}]},AT)
pub=[p['id'] for p in req('GET','/store/auricity_projects')['value']]
check('expired builder project hidden, normal project shown', pub==['pj2'] or set(pub)=={'pj2'}, pub)
print('passed',ok[0],'failed',ok[1])
import sys; sys.exit(1 if ok[1] else 0)
