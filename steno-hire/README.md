# StenoHire

Hire qualified stenographers (male or female) by state and area. A single codebase is used for:

- **Web portal**: any browser, desktop or mobile
- **Android app**: Capacitor project in `app/android`
- **iOS app**: Capacitor project in `app/ios`

```
steno-hire/
├── server/   Node.js + Express REST API, MySQL database
└── app/      React (Vite) UI, packaged for Android/iOS with Capacitor
```

## Features

| Who | What they can do |
|---|---|
| **Employer** (court, advocate, office, department) | Search stenographers by **gender, state/UT, district/area**, shorthand language, qualification, minimum speed, experience, job type, maximum salary and verified-only. Sort by speed, experience, rating or salary. Send a hire request with job title, salary, start date and message. Mark as hired and leave a 1–5 star review. |
| **Stenographer** | Sign up with a profile: gender, location, shorthand/typing speed, languages, qualifications, experience, expected salary, availability. Accept or decline job offers with a reply. |
| **Admin** | Dashboard with counts by gender and state. Verify stenographers' qualifications, which adds a ✔ Verified badge. |

**AI features (Claude):**
- **Describe who you need:** employers type a request in English, Hindi or Hinglish ("ludhiana mein female steno chahiye, hindi 100 wpm, 30k tak") and the search filters are filled in for them.
- **AI Match:** employers describe the job, and the AI reads up to 40 available profiles (within their filters) and ranks the best 10 with a fit score, reasons and concerns. It's told to use gender only when the job description asks for it, and never names, religion or caste. Names and contact details are never sent to the AI.
- **Write my profile:** stenographers get an "About" text drafted from their profile and a few notes, in any language.
- **Draft a hire request:** employers jot rough notes and get a job title, job type and polite message filled into the hire form.

**Login:** everyone signs up with a mobile number verified by a 6-digit SMS code (OTP), and logs in the same way. Adding an email and password is optional and gives a second way to log in.

**Privacy:** a stenographer's phone and email are hidden until they accept an employer's request. After that, both sides see each other's contact details.

All 36 states and union territories of India are built in. Districts/areas are typed by stenographers, and the search's area list shows the areas that have stenographers in the chosen state, with counts.

## 1. Database (MySQL 8)

```sql
CREATE DATABASE stenohire CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'steno'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL ON stenohire.* TO 'steno'@'localhost';
```

The server creates the tables when it starts. To create them yourself, run `server/schema.sql`:

```bash
mysql -u steno -p stenohire < server/schema.sql
```

## 2. API server

```bash
cd server
cp .env.example .env      # then fill in DB_PASSWORD, JWT_SECRET, etc.
npm install
npm run seed              # optional: sample admin, employers and 16 stenographers
npm start                 # http://localhost:4000
```

The server reads its settings from environment variables. `.env.example` lists them all: `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_NAME`, `DB_SOCKET`, `DB_SSL`, `DB_SSL_CA`, `JWT_SECRET`, `CORS_ORIGIN`, `PORT`. Load them with your process manager (systemd, PM2, Docker), or run `node --env-file=.env src/index.js`.

MySQL 8 accepts logins only over TLS or a local socket. Set **one** of these:
- MySQL on the same server: `DB_SOCKET=/var/run/mysqld/mysqld.sock`
- Managed MySQL (AWS RDS, Azure, DigitalOcean): `DB_SSL=true`, plus `DB_SSL_CA=/path/ca.pem` if your provider gives you a CA file

Sample accounts after `npm run seed` (password `password123` for all of them):
`admin@stenohire.test`, `employer@stenohire.test`, `priya.sharma@stenohire.test`.
For OTP login try employer `9811111111` or stenographer Priya Sharma `9876543210`.

### AI features

Set `ANTHROPIC_API_KEY` in `server/.env`. Create a key in the Claude Console (https://platform.claude.com, Settings > API keys). Without a key the AI buttons are hidden and the rest of the site works as before.

- **Model:** `claude-opus-5-6` by default (`AI_MODEL` changes it). This model needs your Anthropic organisation to allow 30-day data retention; under zero data retention, set `AI_MODEL=claude-opus-5-5`.
- **Fallbacks:** requests use the API's server-side fallbacks, so if the model declines a request another model answers it in the same call.
- **Answers are structured:** every answer comes back as JSON that must match a fixed schema, and the server checks it again (for example, only real stenographer IDs and real areas are used).
- **Cost control:** each logged-in user gets at most `AI_LIMIT_PER_HOUR` AI requests per hour (default 30). AI features need a login. Simple requests run at low effort, and AI Match at medium.
- **Safety:** text written by users (profiles, job notes) is passed to the model as data and the prompts tell it not to follow instructions inside it.

### Mobile OTP (SMS)

Pick an SMS provider with `SMS_PROVIDER`:

| Value | Use | Settings |
|---|---|---|
| `console` | Development. The code is printed in the server log and shown on screen; no SMS is sent. Refused when `NODE_ENV=production`. | none |
| `msg91` | India. Register a DLT template whose text contains `##otp##`, e.g. "##otp## is your StenoHire login code. It expires in 5 minutes." | `MSG91_AUTH_KEY`, `MSG91_TEMPLATE_ID`, `MSG91_OTP_VAR` (default `otp`) |
| `twilio` | Other countries, or India with DLT done through Twilio. | `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM` |

Built-in protections:
- Codes are 6 digits and expire after 5 minutes. Each new code cancels the previous one, and a code works only once.
- 5 wrong tries use a code up.
- Each number waits 60 seconds between codes and gets at most 5 per hour. Each IP address gets at most 20 per hour (set `TRUST_PROXY` behind nginx or a load balancer).
- Only a keyed hash of each code is stored, and codes are deleted after a day.
- The "send code" reply is the same whether or not the number has an account.
- Changing the number on an account needs an OTP sent to the new number.

Numbers are stored as `+91XXXXXXXXXX`. Users may type `98765 43210`, `098765-43210` or `+91 98765 43210`.

Upgrading a database created by an earlier version is automatic on start. Existing numbers are converted to `+91…` and marked unverified until their owner logs in with OTP once.

Tests run against a separate `stenohire_test` database, which they empty first:

```bash
DB_USER=steno DB_PASSWORD=... DB_SOCKET=/var/run/mysqld/mysqld.sock npm test
```

## 3. Web portal

```bash
cd app
npm install
npm run dev        # http://localhost:5173, forwards /api to the server on :4000
npm run build      # produces app/dist
```

In production, `npm start` in `server/` also serves `app/dist`, so the portal and the API share one domain. Put it behind HTTPS (nginx, Caddy, or a cloud load balancer).

## 4. Android and iOS apps

The Capacitor CLI needs **Node.js 24+**.

1. Deploy the API on a public **HTTPS** address first. The phone apps cannot reach `localhost`.
2. Set that address in `app/.env`:
   ```
   VITE_API_URL=https://api.your-domain.in
   ```
3. Add the app origins to the server's `CORS_ORIGIN`: `https://localhost` (Android) and `capacitor://localhost` (iOS).

**Android** (Android Studio, or JDK 21 and the Android SDK):

```bash
cd app
npm run android            # build, copy into android/, open Android Studio
# or from the command line:
npx vite build && npx cap sync android && (cd android && ./gradlew assembleRelease)
```

**iOS** (needs a Mac with Xcode):

```bash
cd app
npm run ios                # build, copy into ios/, open Xcode
```

To release, set the signing team in Xcode and the upload keystore in Android Studio. The app ID is `in.stenohire.app` (change it in `capacitor.config.json` before your first release). Replace the default app icons and splash screens; `npx @capacitor/assets generate` creates them from one image.

After any UI change, run `npm run cap:sync` so both native projects get the new build.

## API summary

| Method | Path | Who |
|---|---|---|
| GET | `/api/meta`, `/api/meta/areas?state=` | anyone |
| POST | `/api/auth/otp/send` `{phone}` | anyone |
| POST | `/api/auth/otp/verify` `{phone, code, purpose}`: logs in, or returns a `phoneToken` for a new number | anyone |
| POST | `/api/auth/register` (needs `phoneToken`), `/api/auth/login` (email + password) | anyone |
| GET/PUT | `/api/me` | logged in |
| GET | `/api/stenos?gender=&state=&district=&language=&qualification=&availability=&minShorthand=&minExperience=&maxSalary=&verified=1&q=&sort=&page=` | anyone |
| GET | `/api/stenos/:id` | anyone (contact only after acceptance) |
| POST | `/api/requests` | employer |
| GET | `/api/requests` | employer / steno |
| PATCH | `/api/requests/:id` `{status, reply}` | steno: accept/decline; employer: cancel/hired |
| POST | `/api/requests/:id/review` `{rating, comment}` | employer, after hired |
| POST | `/api/ai/search` `{query}` | logged in |
| POST | `/api/ai/match` `{jobDescription, filters}` | employer, admin |
| POST | `/api/ai/about` `{notes, profile}` | steno |
| POST | `/api/ai/request-draft` `{stenoId, notes}` | employer |
| GET | `/api/admin/stats`, `/api/admin/stenos?verified=0` | admin |
| PATCH | `/api/admin/stenos/:id` `{verified}` | admin |

## Before going live

- Set a long random `JWT_SECRET` and `NODE_ENV=production`. The server refuses to start in production without it.
- Create your own admin account. Remove the seeded sample accounts, or don't run `npm run seed` in production. To make a user an admin: `UPDATE users SET role='admin' WHERE email='you@example.com';`
- Set `SMS_PROVIDER` to `msg91` or `twilio` with real credentials, or mobile login stays off.
- Not built yet, and usually wanted next: certificate uploads for verification, password reset by email/SMS, and push notifications for new job offers.
