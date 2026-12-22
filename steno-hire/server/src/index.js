import express from 'express';
import fs from 'node:fs';
import path from 'node:path';
import { app } from './app.js';
import { migrate } from './db.js';

// Serve the built web portal (app/dist) from the same server when it exists.
const webDir = process.env.WEB_DIR || path.resolve(import.meta.dirname, '../../app/dist');
if (fs.existsSync(webDir)) {
  app.use(express.static(webDir));
  app.get(/^(?!\/api).*/, (_req, res) => res.sendFile(path.join(webDir, 'index.html')));
}

const port = Number(process.env.PORT) || 4000;
await migrate(); // creates tables if missing
app.listen(port, () => console.log(`StenoHire API listening on http://localhost:${port}`));
