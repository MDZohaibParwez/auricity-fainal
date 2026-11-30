# AURICITY — MilesWeb par deploy (sirf auricity.in)

> Ye guide sirf **auricity.in** ke liye hai. cPanel mein baaki 4 domains ko
> bilkul mat chhuna. Har step mein domain dropdown mein **auricity.in** hi
> select karna.

Website ek Node.js app hai (Express + MySQL). Code GitHub par hai. Jab bhi
`main` branch update hoti hai, GitHub Action apne aap site build karke ek
ready **`production`** branch bana deta hai. MilesWeb sirf us branch ko pull
karta hai, server par build nahi karna padta.

---

## 0. Pehle backup (zaroori)

1. cPanel → **File Manager** → auricity.in ka folder (aksar `public_html` ya
   `auricity.in/`): poora folder **Compress** karke download kar lo.
2. cPanel → **phpMyAdmin** → apna purana database → **Export** → download.

## 1. MySQL database

1. cPanel → **MySQL® Databases**
2. *Create New Database*: jaise `auricity` (cPanel isko `cpuser_auricity` bana dega).
3. *Add New User*: jaise `auricity_app`, strong password.
4. *Add User To Database*: user + database select karo → **ALL PRIVILEGES**.
5. Ye 3 cheezein note kar lo: database name, user name, password.
   (Agar pehle se `auricity_properties` table waala DB hai, wahi use kar
   sakte ho: purani properties apne aap naye system mein aa jayengi.)

Tables khud banane ki zarurat nahi hai. App pehli baar start hote hi apne
aap bana leta hai.

## 2. GitHub se code laana (Git Version Control)

1. GitHub par is PR ko `main` mein merge karo. **Actions** tab mein
   "Build production" green hone ka wait karo (2 se 3 minute). Isse
   `production` branch ban jayegi.
2. Repo private hai, isliye MilesWeb ko ek "deploy key" chahiye:
   - cPanel → **SSH Access** → *Manage SSH Keys* → *Generate a New Key*
     (password khaali chhod do) → key **Authorize** karo → *Public key*
     → **View/Download** → poora text copy karo.
   - GitHub → repo → **Settings → Deploy keys → Add deploy key** → paste
     karo (read-only rehne do) → Save.
3. cPanel → **Git™ Version Control** → **Create**
   - Clone URL: `git@github.com:MDZohaibParwez/auricity-fainal.git`
   - Repository Path: `auricity_app` (home folder ke andar, `public_html` ke andar **nahi**)
   - Branch: **production**
   - Create

## 3. Node.js app banana

cPanel → **Setup Node.js App** → **Create Application**

| Field | Value |
|---|---|
| Node.js version | 20 (ya jo sabse naya ho, kam se kam 18) |
| Application mode | **Production** |
| Application root | `auricity_app` |
| Application URL | **auricity.in** (sirf yahi domain) |
| Application startup file | `app.cjs` |

**Environment variables** (isi page par *Add Variable*):

| Name | Value |
|---|---|
| `NODE_ENV` | `production` |
| `MYSQL_HOST` | `localhost` |
| `MYSQL_DATABASE` | step 1 ka database name |
| `MYSQL_USER` | step 1 ka user |
| `MYSQL_PASSWORD` | step 1 ka password |
| `AURICITY_ADMIN_PIN` | apna naya admin PIN (kam se kam 6 characters, `9999` mat rakhna) |
| `GEMINI_API_KEY` | (optional) AI features ke liye |

Phir **Create** → **Run NPM Install** → **Restart**.

> Environment variables ki jagah `auricity_app/.env` file bhi bana sakte ho
> (`.env.example` dekho). `.env` kabhi GitHub par mat daalna.

## 4. Check karo

- `https://auricity.in/api/health` kholo. Isme `"storage":"mysql"` aur
  `"db":"ok"` dikhna chahiye.
- `https://auricity.in/admin` kholo aur apna PIN daalo.
- Admin → **More → Change Admin PIN** se PIN ek baar badal lo. Naya PIN
  database mein encrypted save hota hai.
- Admin → **Backup, Restore & Reset → Export** se pehla backup le lo.

Agar purane server par `data/` folder mein JSON files thi (purana CMS
data), to us folder ko `auricity_app/data/` mein copy karke **Restart** kar
do. Jo data DB mein abhi nahi hai, wo apne aap import ho jayega. Purane
broker/affiliate passwords import nahi hote. Admin unke liye **Reset
Password** button se naya password set kar sakta hai.

## 5. Aage update kaise karna hai

1. Code `main` branch mein aaye → GitHub Action green hone do.
2. cPanel → **Git Version Control** → `auricity_app` → **Manage** →
   **Pull or Deploy** → **Update from Remote**.
3. cPanel → **Setup Node.js App** → auricity.in → **Restart**.
   (Agar `package.json` badla ho to pehle **Run NPM Install**.)

## Problem aaye to

| Dikkat | Kya karein |
|---|---|
| Site par "Database is not reachable" | MYSQL_* variables check karo. User ko DB mein ALL PRIVILEGES diye hain? |
| Admin login: "Admin PIN is not set on the server" | `AURICITY_ADMIN_PIN` variable add karke Restart karo |
| 8 baar galat PIN daalne ke baad lock | 15 minute ruko |
| 503 / app start nahi ho raha | Setup Node.js App → app ke paas log file ka path hota hai, wahan error dekho. Aksar NPM Install chhoot gaya hota hai. |
| Purana design dikh raha hai | Browser cache clear karo (Ctrl+Shift+R) |
