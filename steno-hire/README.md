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
`admin@stenohire.test`, `employer@stenohire.test`, `priya.sharma@stenohire.test`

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
| POST | `/api/auth/register`, `/api/auth/login` | anyone |
| GET/PUT | `/api/me` | logged in |
| GET | `/api/stenos?gender=&state=&district=&language=&qualification=&availability=&minShorthand=&minExperience=&maxSalary=&verified=1&q=&sort=&page=` | anyone |
| GET | `/api/stenos/:id` | anyone (contact only after acceptance) |
| POST | `/api/requests` | employer |
| GET | `/api/requests` | employer / steno |
| PATCH | `/api/requests/:id` `{status, reply}` | steno: accept/decline; employer: cancel/hired |
| POST | `/api/requests/:id/review` `{rating, comment}` | employer, after hired |
| GET | `/api/admin/stats`, `/api/admin/stenos?verified=0` | admin |
| PATCH | `/api/admin/stenos/:id` `{verified}` | admin |

## Before going live

- Set a long random `JWT_SECRET` and `NODE_ENV=production`. The server refuses to start in production without it.
- Create your own admin account. Remove the seeded sample accounts, or don't run `npm run seed` in production. To make a user an admin: `UPDATE users SET role='admin' WHERE email='you@example.com';`
- Not built yet, and usually wanted next: OTP verification of mobile numbers, certificate uploads for verification, password reset by email/SMS, and push notifications for new job offers.
