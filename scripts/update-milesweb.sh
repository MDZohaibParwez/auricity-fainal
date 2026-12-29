#!/usr/bin/env bash
# Updates ONLY the folder of auricity.com on MilesWeb (MyMPanel > Terminal):
#   curl -fsSL https://raw.githubusercontent.com/MDZohaibParwez/auricity-fainal/main/scripts/update-milesweb.sh | bash
# Finds the folder by the page that is live right now, makes a backup, copies the new build over it,
# checks the website and puts the backup back if something is wrong.
# Never touches: api/config.php, uploads/, the database, any other domain.
set -u
SITE=${SITE:-https://auricity.com}
ZIP=${ZIP:-https://github.com/MDZohaibParwez/auricity-fainal/archive/refs/heads/production.zip}
BASE=${BASE:-$HOME}
stop() { echo "RUKA: $1"; echo "Website mein kuch nahi badla."; exit 1; }

now=$(curl -fsSL "$SITE/?t=$RANDOM" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)
[ -n "$now" ] || stop "live website nahi khuli"
dir=""
for d in "$BASE"/auricity.com "$BASE"/auricity.com/public_html "$BASE"/auricity.in "$BASE"/auricity.in/public_html "$BASE"/public_html; do
  [ -f "$d/api/config.php" ] && grep -q "$now" "$d/index.html" 2>/dev/null && { dir=$d; break; }
done
[ -n "$dir" ] || stop "live website ka folder nahi mila (abhi chal raha: $now)"
echo "Folder: $dir"

tmp=$(mktemp -d "$BASE/.auricity-update.XXXXXX") || stop "temp folder nahi bana"
trap 'rm -rf "$tmp"' EXIT
curl -fsSL -o "$tmp/new.zip" "$ZIP" || stop "nayi website download nahi hui"
(cd "$tmp" && unzip -q new.zip) || stop "zip nahi khuli"
new=$(find "$tmp" -mindepth 1 -maxdepth 1 -type d | head -1)
[ -f "$new/index.html" ] && [ -f "$new/api/page.php" ] && [ -f "$new/.htaccess" ] || stop "nayi website adhuri hai"
[ ! -e "$new/api/config.php" ] && [ ! -e "$new/uploads" ] || stop "zip mein aisi file hai jo nahi honi chahiye"
for f in "$new"/api/*.php "$new"/api/lib/*.php; do php -l "$f" >/dev/null 2>&1 || { command -v php >/dev/null && stop "PHP file mein galti: $(basename "$f")"; }; done

bak="$BASE/auricity-backup-$(date +%Y%m%d-%H%M%S).tar.gz"
(umask 077; cd "$dir" && tar --exclude=./uploads --exclude=./old --exclude='./*.zip' -czf "$bak" .) || stop "backup nahi bana"
echo "Backup: $bak"

# The hosting adds its own error pages to .htaccess: keep those lines.
own=$(grep -E '^[[:space:]]*ErrorDocument ' "$dir/.htaccess" 2>/dev/null || true)
[ -n "$own" ] && ! grep -q '^[[:space:]]*ErrorDocument ' "$new/.htaccess" && printf '\n%s\n' "$own" >> "$new/.htaccess"
rm -f "$new/.gitignore" "$new/DEPLOY_MILESWEB.md"
copy() { (cd "$1" && for x in * .htaccess; do [ -e "$x" ] && cp -R "$x" "$dir/"; done); }
copy "$new" || echo "copy mein dikkat"

ok=1; sleep 3
want=$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' "$new/index.html" | head -1)
curl -fsSL "$SITE/?t=$RANDOM" | grep -q "$want" || { ok=0; echo "Nayi website nahi dikhi"; }
curl -fsS "$SITE/api/health?t=$RANDOM" | grep -q '"db":"ok"' || { ok=0; echo "Database check fail"; }
curl -fsS "$SITE/properties/test-$RANDOM" | grep -q '<div id="root"' || { ok=0; echo "Property page check fail"; }
curl -fsS "$SITE/sitemap.xml?t=$RANDOM" | grep -q '<urlset' || { ok=0; echo "Google sitemap check fail"; }
curl -fsS "$SITE/robots.txt?t=$RANDOM" | grep -q '^Sitemap:' || { ok=0; echo "robots.txt check fail"; }
if [ $ok = 1 ]; then echo "HO GAYA: nayi website live hai ($want)"; else
  tar -xzf "$bak" -C "$dir" && echo "Purani website wapas laga di. Is screen ka screenshot bhejo."; exit 1; fi
