<?php
// Copy this file to config.php (same folder) and fill in the values.
// config.php is private: never commit it and never share it.
return [
  // MyMPanel → Databases → MySQL: the database you created for auricity.in
  'db_host' => 'localhost',
  'db_port' => 3306,
  'db_name' => '',   // e.g. aurimoney_auricity
  'db_user' => '',   // e.g. aurimoney_auricityapp
  'db_pass' => '',   // the database user's password

  // First Super Admin PIN (6+ characters). After the first login change it from
  // Admin → More → Change Admin PIN; the new PIN is kept (encrypted) in the database.
  'admin_pin' => '',

  // Optional, FREE: AI for valuation, listing writer and the Admin AI Website Assistant.
  // Gemini key (free): https://aistudio.google.com/apikey  → paste below.
  'gemini_api_key' => '',
  // Optional: Gemini model to try first (leave empty for the built-in list).
  'gemini_model' => '',
  // Groq key (free, backup when Gemini's free limit is used up): https://console.groq.com/keys
  'groq_api_key' => '',

  // Optional: max admin upload size in MB (banner videos). The hosting's PHP
  // upload/post limits also apply.
  'max_upload_mb' => 60,

  // Optional: largest raw clip for social videos in MB (sent in small pieces, so the
  // hosting's upload limit does not matter).
  'max_clip_mb' => 700,

  // Claude connector (MCP server). Leave empty to keep it switched off.
  // Make a long random key on the server terminal with:
  //   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
  // and paste it here. The connector link is then:
  //   https://auricity.com/api/mcp/<this key>
  // Anyone with that link can edit the website, so share it only with the owner.
  // To lock out an old link, put a new key here.
  'mcp_api_key' => '',
  // Online payment for packages (Razorpay). All three empty = online payment stays off.
  // Razorpay Dashboard → Account & Settings → API Keys:
  'razorpay_key_id' => '',          // rzp_live_...  (rzp_test_... only for trying it out)
  'razorpay_key_secret' => '',
  // Razorpay Dashboard → Webhooks → Add: https://auricity.com/api/payments/webhook
  // Make a long password of your own, type the same one there ("Secret") and here:
  'razorpay_webhook_secret' => '',
  // After that: Admin → Payments & GST Bills → fill GST rate + SAC code → switch on.

  // Optional: website address used in links the connector gives (default: the domain it is called on).
  'site_url' => 'https://auricity.com',
];
