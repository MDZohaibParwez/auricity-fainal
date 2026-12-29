# AURICITY — MilesWeb (MyMPanel) par deploy, sirf auricity.in

> **Sirf auricity.in ko chhoona hai.** Account ke baaki domains (aurimoney.in
> etc.), unke folders, databases, Node app aur "Restart" button ko bilkul
> haath nahi lagana.

Website ab normal hosting par chalti hai: website ki files + PHP API (`api/`)
+ MySQL. Node.js ki zarurat nahi hai, isliye ye addon domain par bhi chalti hai.

GitHub ki **`production`** branch mein poori website ready rehti hai.
`main` mein naya code aate hi ye apne aap update ho jaati hai.

---

## 1. Backup (zaroori)

MyMPanel → **File Manager** → `auricity.in` folder → saari files select →
**Compress** → zip download kar lo. Agar auricity.in ka koi purana database
hai to uska bhi export download kar lo.

## 2. PHP version

MyMPanel → **PHP / PHP Settings** (auricity.in): version **8.1 ya usse upar**
chuno. Agar setting poore account ke liye hai aur badalna padta hai, to pehle
check karo ki baaki sites usi version par chal rahi hain. Na ho sake to jo
version hai (7.4+) wahi rehne do.

## 3. MySQL database

MyMPanel → **Databases → MySQL**:
1. Naya database banao, jaise `auricity`.
2. Naya user banao, strong password ke saath.
3. User ko database par **All Privileges** do.
4. Teen cheezein note karo: database ka poora naam, user ka poora naam
   (prefix ke saath) aur password.

Tables khud banane ki zarurat nahi hai, website pehli baar khulte hi apne aap
bana leti hai.

## 4. Files upload karo

1. GitHub par repo kholo → branch **`production`** chuno → **Code → Download
   ZIP**.
2. MyMPanel → File Manager → `auricity.in` folder:
   - Purani files (index.html, assets, etc.) delete ya ek `old` folder mein
     move karo. Step 1 ka backup pehle se hai.
   - ZIP upload karo → **Extract** karo.
   - ZIP ke andar ek folder hoga (`auricity-fainal-production`). Uske
     **andar ki saari files** (`index.html`, `assets/`, `api/`, `.htaccess`,
     ...) seedhe `auricity.in/` mein honi chahiye, subfolder mein nahi.
   - Dhyan rahe ki **`.htaccess`** file bhi aaye. Ye hidden file hai, File
     Manager mein "show hidden files" on karke dekho.

## 5. config.php bharo

`auricity.in/api/` mein `config.example.php` ko copy karke naam
**`config.php`** rakho, phir edit karo:

```php
'db_host' => 'localhost',
'db_name' => '...step 3 ka database name...',
'db_user' => '...step 3 ka user...',
'db_pass' => '...password...',
'admin_pin' => '...naya admin PIN (6+ characters)...',
'gemini_api_key' => '',   // AI ke liye (optional)
```

Save karo. Ye file private hai: browser se khul nahi sakti, aur GitHub par
kabhi mat daalna.

## 6. Check karo

- `https://auricity.in/api/health` kholo. Usme `"db":"ok"` dikhna chahiye.
- `https://auricity.in` aur `https://auricity.in/properties` khul rahe hain.
- `https://auricity.in/admin` kholo aur PIN se login karo. Phir **More →
  Change Admin PIN** se PIN ek baar badal lo.
- `https://auricity.in/api/config.php` kholne par **403 Forbidden** aana
  chahiye. Ye sahi hai.

## Aage update kaise karna hai

**Sabse aasaan (MyMPanel → Terminal → Connect), ek command:**

```
curl -fsSL https://raw.githubusercontent.com/MDZohaibParwez/auricity-fainal/main/scripts/update-milesweb.sh | bash
```

Ye backup leta hai, sirf auricity.com ka folder badalta hai aur kuch galat ho to purani website wapas laga deta hai.

Haath se:

1. Code `main` mein merge hone ke baad GitHub **Actions** green hone do.
2. `production` branch ka ZIP download karke `auricity.in/` mein upload aur
   extract karo, purani files replace karte hue.
3. **`api/config.php` aur `uploads/` folder ko delete mat karna.** Inme aapki
   settings aur uploaded videos hain.

## Online payment chalu karna

[`PAYMENTS_NOTE.md`](./PAYMENTS_NOTE.md) dekho: ek command se Razorpay keys lagti
hain, phir Razorpay mein webhook, phir admin mein GST rate, SAC code aur "Chalu karein".

## Problem aaye to

| Dikkat | Kya karein |
|---|---|
| `/api/health` par `"db":"error"` | `api/config.php` ke DB name, user aur password check karo. User ko All Privileges diye hain? |
| `/api/health` par website ka page aata hai | `.htaccess` upload nahi hui. Hidden files on karke dobara upload karo. |
| Admin login: "Admin PIN is not set" | `config.php` mein `admin_pin` bharo |
| Video upload fail | MyMPanel PHP settings mein `upload_max_filesize` aur `post_max_size` badhao (jaise 64M) |
| 8 galat PIN ke baad lock | 15 minute ruko |
