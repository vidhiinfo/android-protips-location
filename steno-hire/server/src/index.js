import express from 'express';
import fs from 'node:fs';
import path from 'node:path';
import { app } from './app.js';
import { migrate } from './db.js';
import { purgeOldCodes } from './otp.js';
import { provider, smsReady } from './sms.js';

// Serve the built web portal (app/dist) from the same server when it exists.
const webDir = process.env.WEB_DIR || path.resolve(import.meta.dirname, '../../app/dist');
if (fs.existsSync(webDir)) {
  app.use(express.static(webDir));
  app.get(/^(?!\/api).*/, (_req, res) => res.sendFile(path.join(webDir, 'index.html')));
}

const port = Number(process.env.PORT) || 4000;
await migrate(); // creates tables if missing
await purgeOldCodes();
setInterval(() => purgeOldCodes().catch((e) => console.error('OTP cleanup failed:', e.message)), 60 * 60 * 1000).unref();
if (!smsReady()) console.warn(`Mobile OTP login is OFF: SMS_PROVIDER "${provider}" is not configured${provider === 'console' ? ' (console is for development only)' : ''}.`);
else if (provider === 'console') console.warn('SMS_PROVIDER=console: login codes are printed here, not sent. Development only.');
app.listen(port, () => console.log(`StenoHire API listening on http://localhost:${port}`));
