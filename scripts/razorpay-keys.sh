#!/usr/bin/env bash
# Puts the Razorpay keys into api/config.php of auricity.com (MyMPanel > Terminal):
#   curl -fsSL https://raw.githubusercontent.com/MDZohaibParwez/auricity-fainal/main/scripts/razorpay-keys.sh | bash
# You type the keys yourself; they are not shown, not logged and go only to Razorpay (to check them) and into config.php.
# Changes only the three razorpay_* lines. The old config.php is kept outside the website folder.
# Online payment still stays off until it is switched on in Admin > Payments & GST Bills.
set -u
BASE=${BASE:-$HOME}; API=${API:-https://api.razorpay.com/v1}; TTY=${TTY:-/dev/tty}
stop() { echo "RUKA: $1"; echo "config.php mein kuch nahi badla."; exit 1; }
command -v php >/dev/null || stop "php command nahi mili"
dir=""
for d in "$BASE"/auricity.com "$BASE"/auricity.com/public_html; do [ -f "$d/api/config.php" ] && { dir=$d; break; }; done
[ -n "$dir" ] || stop "auricity.com ka config.php nahi mila"
[ -f "$dir/api/lib/payments.php" ] || stop "pehle website update karo (update-milesweb.sh), payment wala code abhi live nahi hai"
exec 3<"$TTY" || stop "terminal se type nahi ho pa raha"

echo "Folder: $dir"
echo "Razorpay Dashboard > Account & Settings > API Keys se dono cheezein copy karke yahan paste karo."
# The Secret stays hidden, so say how much arrived: pasted twice or the wrong thing pasted is the usual mistake.
ok=""; id=""
for try in 1 2 3; do
  if [ -z "$id" ]; then
    printf 'Key ID (rzp_live_...): '; IFS= read -r id <&3; id=$(printf %s "$id" | tr -d '[:space:]')
    [[ $id =~ ^rzp_(live|test)_[A-Za-z0-9]{6,}$ ]] || { echo "Ye Key ID nahi hai: wo rzp_live_ ya rzp_test_ se shuru hoti hai. Dobara paste karo."; id=""; continue; }
  fi
  printf 'Key Secret (EK baar paste karo, dikhega nahi, phir Enter): '; IFS= read -rs secret <&3; echo
  secret=$(printf %s "$secret" | tr -d '[:space:]'); n=${#secret}
  if [ "$n" -gt 0 ] && [ $((n % 2)) -eq 0 ] && [ "${secret:0:n/2}" = "${secret:n/2}" ]; then secret=${secret:0:n/2}; n=$((n / 2)); echo "Secret do baar paste hua tha, ek hi liya."; fi
  if [[ $secret == rzp_* ]]; then echo "Ye Secret nahi, Key ID hai. Secret copy karke dobara paste karo."; continue; fi
  [[ $secret =~ ^[A-Za-z0-9_-]{10,}$ ]] || { echo "Key Secret sahi se paste nahi hua ($n akshar mile). Dobara paste karo."; continue; }
  echo "Secret mila: $n akshar."
  code=$(printf 'user = "%s:%s"\n' "$id" "$secret" | curl -sS -m 25 -K - -o /dev/null -w '%{http_code}' "$API/orders?count=1")
  case $code in
    200) echo "Razorpay ne keys maan li."; ok=1; break ;;
    401) echo "Razorpay ne mana kiya: ye Key ID aur Secret ek jodi ke nahi hain, ya key band ho chuki hai."; [ "$n" = 24 ] || echo "(Razorpay ka Secret aam taur par 24 akshar ka hota hai, ye $n ka hai.)"; id="" ;;
    *) stop "Razorpay se baat nahi ho payi (jawab: $code), thodi der baad try karo" ;;
  esac
done
[ -n "$ok" ] || stop "sahi keys nahi mili"

hook=$(printf '%s\n%s\n' "$id" "$secret" | php -r '
  [$id, $sec] = array_map("trim", explode("\n", stream_get_contents(STDIN)));
  [, $file, $keep] = $argv;
  $bad = function ($m) { fwrite(STDERR, "$m\n"); exit(1); };
  $old = require $file; if (!is_array($old)) $bad("config.php samajh nahi aayi");
  $hook = (string)($old["razorpay_webhook_secret"] ?? ""); if (strlen($hook) < 12) $hook = bin2hex(random_bytes(20));
  $new = ["razorpay_key_id" => $id, "razorpay_key_secret" => $sec, "razorpay_webhook_secret" => $hook];
  $src = file_get_contents($file);
  $src = preg_replace("/^[ \t]*[\x27\"]razorpay_(key_id|key_secret|webhook_secret)[\x27\"]\s*=>.*\R/m", "", $src);
  $add = ""; foreach ($new as $k => $v) $add .= "  " . var_export($k, true) . " => " . var_export($v, true) . ",\n";
  $src = preg_replace_callback("/^\s*return\s*(\[|array\s*\()[ \t]*\R?/m", fn($m) => rtrim($m[0]) . "\n" . $add, $src, 1, $n);
  if ($n !== 1) $bad("config.php mein return [ nahi mila");
  umask(0077);
  $tmp = "$keep.new.php"; file_put_contents($tmp, $src);
  $got = null; try { $got = require $tmp; } catch (Throwable $e) {}
  $want = array_merge($old, $new); if (is_array($got)) { ksort($got); } ksort($want);
  if ($got !== $want) { unlink($tmp); $bad("nayi config.php sahi nahi bani"); }
  if (!copy($file, $keep)) { unlink($tmp); $bad("backup nahi bana"); }
  $ok = file_put_contents($file, $src) === strlen($src); unlink($tmp);
  if (!$ok) { copy($keep, $file); $bad("config.php likhi nahi gayi"); }
  echo $hook;
' "$dir/api/config.php" "$BASE/auricity-config-backup-$(date +%Y%m%d-%H%M%S).txt") || stop "upar wali wajah dekho"

echo
echo "HO GAYA: keys config.php mein lag gayi. Payment tabhi khulega jab admin se Chalu karoge."
echo
echo "Ab Razorpay Dashboard > Account & Settings > Webhooks > Add New Webhook:"
echo "  URL:    https://auricity.com/api/payments/webhook"
echo "  Secret: $hook"
echo "  Events: payment.captured, payment.failed, order.paid, refund.processed"
echo "(Secret ka screenshot kisi ko mat bhejna.)"
echo
echo "Phir auricity.com/admin > Payments & GST Bills: GST rate aur SAC code bharo, phir Chalu karein."
