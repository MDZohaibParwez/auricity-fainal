// Startup file for MilesWeb cPanel → "Setup Node.js App" (Phusion Passenger).
// Set "Application startup file" to: app.cjs
process.env.NODE_ENV = process.env.NODE_ENV || 'production';
require('./dist/server.cjs');
