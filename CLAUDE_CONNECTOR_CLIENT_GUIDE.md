# Auricity website ko Claude se chalayein

Ab aap Claude se baat karke hi website ka kaam kar sakte hain: property daalna,
photos lagana, blog likhna, footer ya phone number badalna, leads dekhna. Admin
panel kholne ki zaroorat nahi.

## 1. Ek baar ka setup (5 minute)

Aapko ek **connector link** milega jo `https://auricity.com/api/mcp/...` se shuru hota hai.
Ye link password jaisa hai: kisi ko mat bhejiye.

1. Computer ya phone ke browser mein **claude.ai** kholiye aur apne Claude account se login kijiye
   (Pro plan best rahega).
2. **Settings → Connectors** mein jaiye.
3. **Add custom connector** dabaiye.
4. Name likhiye: `Auricity Website`
5. URL wale box mein apna connector link paste kijiye.
6. **Add** dabaiye. Bas, ho gaya.

Phone ke Claude app mein bhi ye connector apne aap aa jayega.

Naye chat mein neeche **+** ya tools wale button mein dekh lijiye ki "Auricity Website" chalu hai.
Pehli baar Claude kisi kaam ki permission maange to **Allow** dabaiye
(roz ke kaam ke liye "Always allow" bhi chun sakte hain; delete wale kaam par
Claude hamesha pehle aapse poochega).

## 2. Kya-kya bol sakte hain (examples)

**Property**
- "CIDCO N-7 mein 2 BHK flat sale ke liye daalo, 65 lakh, 950 sq.ft, 3rd floor, lift aur parking hai."
- "Jalna Road wali shop ka price 48 lakh kar do."
- "Garkheda wali property website se hata do (hide)."
- "Pending listings dikhao jo owners ne daali hain, aur pehli wali approve kar do."

**Photos**
- "Is property ke liye photos lagani hain." → Claude ek link dega. Link phone par kholiye,
  **Photos chuniye** dabaiye, gallery se photos select kijiye. Upload hone ke baad Claude ko
  likhiye "photos ho gayi". Claude photos property par laga dega.
- Google Drive ya kisi website ka photo link ho to seedha chat mein bhej dijiye.

**Blog**
- "Sambhajinagar mein home loan lene ke 7 tips par ek blog likho aur publish kar do."
- "Ye blog kal subah 9 baje publish karna." (schedule)
- "Is blog ka SEO title aur description theek kar do."

**Website ka koi bhi hissa**
- "Footer mein phone number 80105 06030 ki jagah 98xxx xxxxx kar do."
- "About Us page ki heading badlo."
- "Home page ke upar wala pill '0% Brokerage • 100% Direct Owner Homes' ki jagah 'Zero Brokerage • Verified Owners' likh do."
- "Home page par Testimonials section chhupa do."
- "Website par 'Free Site Visit' wala text kahan-kahan hai?"

**Packages**
- "Broker ke liye Gold package banao: ₹4,499, 9 mahine, 15 listings."
- "Ram broker ko Professional package de do, 6 mahine ke liye." (paisa milne ke baad)
- "CIDCO wali owner listing ko Premium kar do."
- "Sky Towers project ko Gold builder package do."
- "Broker Professional package ka price 3,499 kar do."

**Screenshot bhejkar theek karwana**
- Website par kuch galat dikhe to screenshot lijiye, chat mein bhejiye aur likhiye: "Ye theek karo".
  Claude dekhega ki dikkat kahan hai (property chhupi hui, photo gayab, galat number, purana text) aur
  wahin theek karke page ka link dega.
- Agar dikkat website ke design ya button ki ho, to Claude saaf bata dega ki iske liye website update
  chahiye, aur developer ke liye note likh dega.

**Social videos (Facebook, Instagram, YouTube, Google)**
- "Satara Parisar wale bungalow ka video banao." → Claude phone ka link dega. Link kholkar kachchi clips
  chuniye aur "Ho gaya, video bana do" dabaiye. Editing aur posting apne aap hogi.
- "Is property ki photos se hi video bana do."
- "Kaun kaun se video post ho gaye? Links do."
- "Kal wala video roko." / "Isko abhi post kar do."
- Achhi clip: phone khada, har jagah 5-8 second, dheere chaliye, bahar se shuru karke andar jaiye.

**Leads aur messages**
- "Is hafte kitni leads aayi? Sab dikhao."
- "Ravi wali lead ko 'Site Visit' status do aur note likho: Sunday 11 baje."

## 3. Galti ho jaye to

- Claude har badlav ka record rakhta hai. Bolein: "Aaj Claude ne kya-kya badla?"
- Kuch galat ho gaya ho to: "Pichhla badlav wapas kar do." Claude pehle batayega kya wapas
  hoga, aapke "haan" ke baad hi karega.
- Kuch bhi delete karne se pehle Claude aapse poochega.

## 4. Dhyan rakhein

- Connector link kisi ko mat bhejiye. Link galat haath mein chala jaye to Zohaib ko bataiye,
  naya link 2 minute mein ban jayega aur purana band ho jayega.
- Blog roz 1-2 achhe, original aur local (Sambhajinagar) topics par rakhiye. Ek din mein
  bahut saare blog daalne se Google website ko spam samajh sakta hai.
- Agar Claude bole ki koi section "built-in default" par hai, to wo hissa ek baar admin panel
  mein kholkar save kar dijiye; uske baad Claude use badal payega.
