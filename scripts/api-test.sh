#!/usr/bin/env bash
# API contract tests. Run against a server with a FRESH database:
#   scripts/api-test.sh http://127.0.0.1:8080 <ADMIN_PIN>
set -u
B="${1:-http://127.0.0.1:8080}/api"; PIN="${2:?admin pin}"
J='content-type: application/json'
pass=0; failn=0
check(){ if [[ "$2" == *"$3"* ]]; then pass=$((pass+1)); else failn=$((failn+1)); echo "FAIL: $1"; echo "   got: ${2:0:300}"; echo "   want: $3"; fi; }
tok(){ python3 -c 'import sys,json;print(json.load(sys.stdin).get("token") or "")'; }

check health "$(curl -s $B/health)" '"db":"ok"'
check "wrong pin" "$(curl -s -XPOST $B/auth/admin/login -H "$J" -d '{"pin":"000000"}')" 'Invalid PIN'
AT=$(curl -s -XPOST $B/auth/admin/login -H "$J" -d "{\"pin\":\"$PIN\"}" | tok); check "admin token" "${#AT}" '1'
check "admin check" "$(curl -s $B/auth/admin/check -H "x-auricity-auth: $AT")" '"admin":true'

# settings: public write refused, admin pin never stored/returned
check "visitor settings write" "$(curl -s -XPUT $B/store/auricity_settings -H "$J" -d '{"value":{"supportPhone":"hack"}}')" 'Admin login required'
check "admin settings write" "$(curl -s -XPUT $B/store/auricity_settings -H "$J" -H "x-auricity-auth: $AT" -d '{"value":{"supportPhone":"+91 1","adminPin":"9999","customFields":{},"requireLoginForEnquiries":true}}')" '"ok":true'
S=$(curl -s $B/store/auricity_settings); check "settings public" "$S" '"supportPhone":"+91 1"'
[[ "$S" == *adminPin* ]] && { failn=$((failn+1)); echo "FAIL: adminPin leaked"; } || pass=$((pass+1))
check "empty object kept" "$S" '"customFields":{}'
check "unknown key" "$(curl -s $B/store/auricity_nope)" 'Not found'
check "missing content key" "$(curl -s $B/store/auricity_projects)" '"value":null'

# owner accounts
check "weak pw" "$(curl -s -XPOST $B/auth/user/register -H "$J" -d '{"record":{"id":"acct-1","name":"Ravi","email":"ravi@x.in","phone":"9876543210"},"password":"abcdefgh"}')" 'letter aur ek number'
UT=$(curl -s -XPOST $B/auth/user/register -H "$J" -d '{"record":{"id":"acct-1","name":"Ravi","email":"ravi@x.in","phone":"9876543210"},"password":"Ghar2026x"}' | tok); check "user token" "${#UT}" '1'
check "dup register" "$(curl -s -XPOST $B/auth/user/register -H "$J" -d '{"record":{"id":"acct-2","name":"R","email":"ravi@x.in","phone":"1111111111"},"password":"Ghar2026x"}')" 'already exists'
check "login by phone" "$(curl -s -XPOST $B/auth/user/login -H "$J" -d '{"login":"+91 98765 43210","password":"Ghar2026x"}')" '"approved":true'
check "login wrong pw" "$(curl -s -XPOST $B/auth/user/login -H "$J" -d '{"login":"ravi@x.in","password":"nope1234"}')" 'Incorrect'

# properties
check "visitor post property" "$(curl -s -XPUT $B/store/auricity_properties -H "$J" -d '{"value":[{"id":"v1","title":"X"}]}')" 'Pehle login'
check "owner post 1" "$(curl -s -XPUT $B/store/auricity_properties -H "$J" -H "x-auricity-auth: $UT" -d '{"value":[{"id":"u1","title":"Flat 1","approvalStatus":"approved","published":true}]}')" '"saved":1'
check "owner post 2" "$(curl -s -XPUT $B/store/auricity_properties -H "$J" -H "x-auricity-auth: $UT" -d '{"value":[{"id":"u2","title":"Flat 2"}]}')" '"saved":1'
check "owner post 3 (limit)" "$(curl -s -XPUT $B/store/auricity_properties -H "$J" -H "x-auricity-auth: $UT" -d '{"value":[{"id":"u3","title":"Flat 3"}]}')" 'free listings poori'
check "public hides pending" "$(curl -s $B/store/auricity_properties)" '"value":[]'
check "owner sees own pending" "$(curl -s $B/store/auricity_properties -H "x-auricity-auth: $UT")" '"approvalStatus":"pending"'
check "admin approves" "$(curl -s -XPUT $B/store/auricity_properties -H "$J" -H "x-auricity-auth: $AT" -d '{"value":[{"id":"u1","title":"Flat 1","ownerUserId":"acct-1","approvalStatus":"approved","published":true}],"knownIds":[]}')" '"saved":1'
check "public sees approved" "$(curl -s $B/store/auricity_properties)" '"id":"u1"'
check "owner delete own" "$(curl -s -XDELETE $B/store/auricity_properties/u2 -H "x-auricity-auth: $UT")" '"ok":true'
check "visitor delete" "$(curl -s -XDELETE $B/store/auricity_properties/u1)" 'Not allowed'

# leads
check "visitor lead (login req)" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -d '{"value":[{"id":"l1","name":"A","phone":"9"}]}')" 'Pehle login'
check "user lead" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -H "x-auricity-auth: $UT" -d '{"value":[{"id":"l2","name":"Ravi","phone":"9876543210","assignedBrokerId":"x"}]}')" '"saved":1'
L=$(curl -s $B/store/auricity_leads -H "x-auricity-auth: $UT"); check "user sees own lead" "$L" '"submittedByUserId":"acct-1"'
check "lead status default" "$L" '"status":"new"'
[[ "$L" == *assignedBrokerId* ]] && { failn=$((failn+1)); echo "FAIL: visitor set assignedBrokerId"; } || pass=$((pass+1))
check "visitor reads no leads" "$(curl -s $B/store/auricity_leads)" '"value":[]'
check "bad lead rejected" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -H "x-auricity-auth: $UT" -d '{"value":[{"id":"l9","name":"NoPhone"}]}')" 'Not allowed'
curl -s -XPUT $B/store/auricity_settings -H "$J" -H "x-auricity-auth: $AT" -d '{"value":{"requireLoginForEnquiries":false}}' >/dev/null
check "guest lead when allowed" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -d '{"value":[{"id":"l3","name":"Guest","phone":"9111111111"}]}')" '"saved":1'
check "admin deletes only known" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -H "x-auricity-auth: $AT" -d '{"value":[],"knownIds":["l2"]}')" '"deleted":1'
check "other lead kept" "$(curl -s $B/store/auricity_leads -H "x-auricity-auth: $AT")" '"id":"l3"'
check "delta save" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -H "x-auricity-auth: $AT" -d '{"value":[{"id":"l3","name":"Guest2","phone":"9111111111"}],"allIds":["l3","l5x"],"knownIds":["l3"]}')" '"saved":1'
check "delta keeps rest" "$(curl -s $B/store/auricity_leads -H "x-auricity-auth: $AT")" '"name":"Guest2"'
check "auth header reaches php" "$(curl -s $B/health -H 'x-auricity-auth: test')" '"authHeaderSeen":true'

# brokers
check "broker register" "$(curl -s -XPOST $B/auth/broker/register -H "$J" -d '{"record":{"id":"br1","status":"approved","personal":{"fullName":"R","mobile":"9822019988","email":"r@x.in","password":"x"}},"password":"Broker2026"}')" '"status":"under_review"'
check "broker pending login" "$(curl -s -XPOST $B/auth/broker/login -H "$J" -d '{"login":"9822019988","password":"Broker2026"}')" '"approved":false'
check "public no brokers" "$(curl -s $B/store/auricity_broker_applications_v1)" '"value":[]'
check "admin approve broker" "$(curl -s -XPUT $B/store/auricity_broker_applications_v1 -H "$J" -H "x-auricity-auth: $AT" -d '{"value":[{"id":"br1","status":"approved","personal":{"fullName":"R","mobile":"9822019988","email":"r@x.in"}}],"knownIds":["br1"]}')" '"saved":1'
BT=$(curl -s -XPOST $B/auth/broker/login -H "$J" -d '{"login":"r@x.in","password":"Broker2026"}' | tok); check "broker token" "${#BT}" '1'
check "broker self-approve blocked" "$(curl -s -XPUT $B/store/auricity_broker_applications_v1 -H "$J" -H "x-auricity-auth: $BT" -d '{"value":[{"id":"br1","status":"rejected","personal":{"fullName":"R2","mobile":"9822019988"}}]}'; curl -s $B/store/auricity_broker_applications_v1 -H "x-auricity-auth: $BT")" '"status":"approved"'
check "broker lead stamped" "$(curl -s -XPUT $B/store/auricity_leads -H "$J" -H "x-auricity-auth: $BT" -d '{"value":[{"id":"l5","name":"B","phone":"9000000000"}]}'; curl -s $B/store/auricity_leads -H "x-auricity-auth: $BT")" '"assignedBrokerId":"br1"'
check "broker property live" "$(curl -s -XPUT $B/store/auricity_properties -H "$J" -H "x-auricity-auth: $BT" -d '{"value":[{"id":"b1","title":"Broker flat","published":true}]}'; curl -s $B/store/auricity_properties)" '"brokerId":"br1"'

# affiliates
check "aff register" "$(curl -s -XPOST $B/auth/affiliate/register -H "$J" -d '{"record":{"id":"af1","affiliateId":"AUR-AF-1","fullName":"A","mobile":"9333333333","email":""},"password":"Aff20266x"}')" '"ok":true'
curl -s -XPUT $B/store/auricity_affiliate_applications_v1 -H "$J" -H "x-auricity-auth: $AT" -d '{"value":[{"id":"af1","affiliateId":"AUR-AF-1","fullName":"A","mobile":"9333333333","status":"approved"}],"knownIds":["af1"]}' >/dev/null
FT=$(curl -s -XPOST $B/auth/affiliate/login -H "$J" -d '{"login":"9333333333","password":"Aff20266x"}' | tok); check "aff token" "${#FT}" '1'
check "aff referral" "$(curl -s -XPUT $B/store/auricity_affiliate_referrals_v1 -H "$J" -H "x-auricity-auth: $FT" -d '{"value":[{"id":"r1","ownerPhone":"9","dealStatus":"Sold / Deal Closed"}]}'; curl -s $B/store/auricity_affiliate_referrals_v1 -H "x-auricity-auth: $FT")" '"dealStatus":"Open"'

# password change + admin reset
check "change pw" "$(curl -s -XPOST $B/auth/user/change-password -H "$J" -H "x-auricity-auth: $UT" -d '{"id":"acct-1","currentPassword":"Ghar2026x","newPassword":"Naya2026y"}')" '"ok":true'
check "login new pw" "$(curl -s -XPOST $B/auth/user/login -H "$J" -d '{"login":"ravi@x.in","password":"Naya2026y"}')" '"ok":true'
check "admin reset pw" "$(curl -s -XPOST $B/auth/broker/change-password -H "$J" -H "x-auricity-auth: $AT" -d '{"id":"br1","newPassword":"Reset2026z"}')" '"ok":true'

# contact + docs + media
check "contact post" "$(curl -s -XPOST $B/contact/messages -H "$J" -d '{"name":"X","email":"x@y.in","subject":"Hi","inquiryType":"Buy","message":"Hello there ok"}')" '"ok":true'
check "contact list visitor" "$(curl -s $B/contact/messages)" 'Admin login required'
check "contact list admin" "$(curl -s $B/contact/messages -H "x-auricity-auth: $AT")" '"subject":"Hi"'
K=$(curl -s -XPOST $B/broker/documents -H "$J" -d "{\"data\":\"$(echo hello | base64)\",\"name\":\"a.pdf\",\"type\":\"application/pdf\"}" | python3 -c 'import sys,json;print(json.load(sys.stdin)["storageKey"])')
check "doc visitor" "$(curl -s $B/broker/documents/$K)" 'Admin authorization'
check "doc admin" "$(curl -s "$B/broker/documents/$K?auth=$AT")" 'hello'
check "media visitor" "$(curl -s -XPOST $B/media -H 'content-type: video/mp4' --data-binary 'xxxx')" 'Admin login required'
U=$(curl -s -XPOST $B/media -H "x-auricity-auth: $AT" -H 'content-type: video/mp4' --data-binary 'fakevideo' | python3 -c 'import sys,json;print(json.load(sys.stdin).get("url",""))')
check "media url" "$U" '/uploads/'
check "media served" "$(curl -s ${B%/api}$U)" 'fakevideo'

# backup / reset / restore / pin
curl -s -XPUT $B/store/auricity_projects -H "$J" -H "x-auricity-auth: $AT" -d '{"value":[{"id":"pj1","name":"Tower A"}]}' >/dev/null
curl -s $B/admin/backup -H "x-auricity-auth: $AT" > /tmp/claude-0/-home-user-auricity-fainal/3ace6ea8-8114-5a76-b371-ebbbc3c0238a/scratchpad/bk.json
check "reset" "$(curl -s -XPOST $B/admin/reset-content -H "x-auricity-auth: $AT")" 'auricity_projects'
check "after reset" "$(curl -s $B/store/auricity_projects)" '"value":null'
check "restore" "$(curl -s -XPOST $B/admin/restore -H "$J" -H "x-auricity-auth: $AT" --data-binary @/tmp/claude-0/-home-user-auricity-fainal/3ace6ea8-8114-5a76-b371-ebbbc3c0238a/scratchpad/bk.json)" 'auricity_projects'
check "after restore" "$(curl -s $B/store/auricity_projects)" 'Tower A'
check "change pin" "$(curl -s -XPOST $B/auth/admin/change-pin -H "$J" -H "x-auricity-auth: $AT" -d "{\"currentPin\":\"$PIN\",\"newPin\":\"777888\"}")" '"ok":true'
check "new pin works" "$(curl -s -XPOST $B/auth/admin/login -H "$J" -d '{"pin":"777888"}')" 'token'
curl -s -XPOST $B/auth/admin/change-pin -H "$J" -H "x-auricity-auth: $AT" -d "{\"currentPin\":\"777888\",\"newPin\":\"$PIN\"}" >/dev/null
check "valuation" "$(curl -s -XPOST $B/ai/valuation -H "$J" -d '{"locality":"Garkheda Parisar","propertyType":"Apartment","carpetArea":1000}')" '"fairPrice":4900000'
check "home-editor admin only" "$(curl -s -XPOST $B/ai/home-editor -H "$J" -d '{"instruction":"x"}')" 'Admin login required'
for i in 1 2 3 4 5 6 7 8 9; do R=$(curl -s -o /dev/null -w "%{http_code}" -XPOST $B/auth/admin/login -H "$J" -d '{"pin":"1"}'); done
check "pin lockout" "$R" '429'

# Claude connector (MCP). Runs when the server's config has mcp_api_key = $MCP_KEY.
if [ -n "${MCP_KEY:-}" ]; then
  M="$B/mcp/$MCP_KEY"
  mcp(){ curl -s -XPOST "$M" -H "$J" -d "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$1\",\"arguments\":$2}}"; }
  check "mcp wrong key" "$(curl -s -XPOST $B/mcp/nope -H "$J" -d '{}')" 'Wrong or missing connector key'
  check "mcp init" "$(curl -s -XPOST "$M" -H "$J" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}')" '"protocolVersion":"2025-06-18"'
  check "mcp bearer" "$(curl -s -XPOST $B/mcp -H "$J" -H "Authorization: Bearer $MCP_KEY" -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}')" '"create_property"'
  R=$(mcp create_property '{"title":"MCP Test Flat","listing_type":"sale","property_type":"Apartment","price":6500000,"locality":"CIDCO"}')
  check "mcp create property" "$R" 'Property added'
  PID=$(printf '%s' "$R" | python3 -c 'import sys,json,re;print(re.search(r"prop-[0-9-]+",json.load(sys.stdin)["result"]["content"][0]["text"]).group(0))')
  check "mcp property public" "$(curl -s $B/store/auricity_properties)" 'MCP Test Flat'
  check "mcp delete needs confirm" "$(mcp delete_property "{\"id\":\"$PID\"}")" 'Nothing deleted yet'
  check "mcp delete" "$(mcp delete_property "{\"id\":\"$PID\",\"confirm\":true}")" 'Property deleted'
  mcp create_blog '{"title":"Draft MCP","content":"text","status":"draft"}' >/dev/null
  P=$(curl -s $B/store/auricity_cms_blogs)
  [[ "$P" == *"Draft MCP"* ]] && { failn=$((failn+1)); echo "FAIL: draft blog visible to visitors"; } || pass=$((pass+1))
  check "mcp activity log" "$(mcp get_activity_log '{"limit":5}')" 'delete_property'
fi

echo "passed: $pass  failed: $failn"
[ $failn -eq 0 ]
