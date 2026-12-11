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
];
