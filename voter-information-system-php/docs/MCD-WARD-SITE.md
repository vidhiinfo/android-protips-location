# MCD ward site (MCD Election 2027)

The same Voter Information System, run **ward-based instead of assembly-based**. The **Ward No is the key and the
entry point**: you choose a ward when you log in, and every feature works per ward — voter list and search, field survey,
workers and panna, dashboard, 15 reports, analytics, poll day and war room, results, grievances, SMS / WhatsApp,
birthdays, festival cards, labels, roll update, privacy and backups.

## Switch a site to wards

Either in `.env`:

```
BRAND_LEVEL=mcd
```

or on screen: **Admin > Settings > Site type > MCD Ward**.

What changes:

| | Assembly site | MCD ward site |
|---|---|---|
| Login drop-down | Assembly | **Ward** (250 Delhi wards), "MCD Ward · 250 wards" badge, own colour |
| Key of voters, booths, candidates, results, logins | Assembly No | **Ward No** |
| Wording (all 9 languages) | Assembly, Assembly-wise summary, Assembly in-charge … | Ward, Ward-wise summary, Ward in-charge … |
| Lok Sabha screen / Lok Sabha in-charge | available | **not shown** |
| Assembly filters | Assembly + Ward No inside it | **only Ward** (the old "Ward No inside an assembly" field is switched off) |
| Village/Ward field | Village/Ward | **Colony/Locality** |
| "All Wards" / "All Assemblies" login | any role | **super admin only** (Administrator role); every other login must have a ward |

Nothing is converted in the database: on a ward site the constituency column (`assembly_no` in every table) simply holds
the ward number. Switching back to `assembly` restores the assembly wording and screens.

## Load the 250 Delhi wards

`db/delhi-mcd-wards.csv` has **Ward No**, **Ward Name** and **Ward Name (Hindi)** for all 250 wards, taken from the State
Election Commission Delhi RO list for the MCD General Election 2022 (No. F. 10(10)/SEC/MCD/General Election/2022/7401,
dated 28-10-2022). Spellings are as printed in that list (e.g. "Nanagloi Jat", "Pachim Vihar"); only "kalkaji" was
capitalised. The Hindi names are transliterations of those English names (the official list is in English); check
and correct them in Masters > Wards if your official Hindi spelling differs.

* **Shared hosting / MySQL**: phpMyAdmin > the MCD site's database > Import > `db/delhi-mcd-wards.sql`.
  Run it only on the MCD site's database: it replaces the assembly list.
* Names can be corrected and Hindi names added in **Masters > Wards**.

## MCD 2022 result (ward-wise)

The official result of the MCD General Election 2022 for all 250 wards is included, so Results, the
Planner and reports can compare 2027 with last time:

- every candidate in ballot order, English and Hindi name, party and symbol (SEC Delhi **Form 7**,
  list of contesting candidates), plus NOTA;
- every candidate's total votes, NOTA, rejected and tendered votes (SEC Delhi **Form 18**, return of election).
  Each ward's candidate votes add up to its total valid votes; the seats come to AAP 134, BJP 104, INC 9, IND 3.

Load it into a site that already runs:

```
mysql -u USER -p DBNAME < db/upgrade-2026-12-seat-totals.sql
mysql -u USER -p DBNAME < db/mcd-2022-results.sql
```

or `php artisan migrate && php artisan db:seed --class=Mcd2022ResultsSeeder` (data in
`database/data/mcd-2022-results.json`). Both are safe to run again. The complete database download already has it.

These are ward totals: Results > Contest shows "Official result" instead of booths reported. When booth-wise
figures are entered (Results > Entry, or a Form 20 style import) for a ward, they take its place.

**Booth-wise (SEC Delhi Form 17)** is loaded ward by ward as the scanned result sheets are read. Every ward loaded
adds up booth by booth to its official total for every candidate, and to SEC's counting-round summary round by round.
Loaded so far:
Patel Nagar assembly (AC 24): wards 85 West Patel Nagar (55 polling stations, 5 postal), 86 East Patel Nagar
(46, 16 postal), 87 Ranjeet Nagar (46, 12 postal) and 88 Baljeet Nagar (42, 1 postal), each matching the totals rows
of its Form 17.
Moti Nagar assembly (AC 25) wards 89 Karam Pura (61 polling stations incl. 54A, 12 postal), 90 Moti
Nagar (51, 3 postal) and 91 Ramesh Nagar (55, 13 postal; booths 56 onward appear as one row "56+" because the last
page of SEC's Form 17 for that ward is missing, so only their combined counting-round total is known).
Madipur assembly (AC 26): wards 92 Punjabi Bagh (56 polling stations, 48 postal), 93 Madipur (50, 55 postal)
and 94 Raghubir Nagar (57, 26 postal), each matching the totals rows of its Form 17.
Rajouri Garden assembly (AC 27): wards 95 Vishnu Garden (61 polling stations, 11 postal), 96 Rajouri Garden
(58, 18 postal) and 97 Chaukhandi Nagar (47, 12 postal), each matching SEC's counting-round summary round by round. Postal ballots
and combined rows are shown under the booth table and are not counted as polling stations. These rows are kept in
`seat_booth_results`, apart from `booth_results` (figures entered against the current roll's booths).

Notes kept with the data (`seat_polls.note`): ward 27 (the sheet's valid figure includes 8 rejected postal ballots);
wards 62 and 63 (SEC's Form 18 file for them is ward 61's sheet, so totals are from the Form 17 result sheet);
wards 132 and 165 (two candidates with the same name, matched by ballot order and the declared winner);
wards 175 and 199 (SEC's file is the Form 17 round summary, postal ballots included).

## Users

* **Super admin** = a login with the **Administrator** role. Only a super admin may choose **All Wards** at login or be
  saved without a ward.
* Every other login (operator, viewer, ward in-charge, booth agent …) must be given a ward in **Admin > Users**; it can
  be narrowed further to booths or a serial range (access area).

## Import a ward roll

Excel import and Roll update read ward-wise sheets directly: a **Ward** or **Ward No** column (e.g. `102` or `Ward 102`)
fills the key. An **AC No / Assembly** column on a ward roll is ignored. Without a Ward column, pick the ward on the
import page.

## Try it on your PC

```bash
cp .env.demo .env && echo "BRAND_LEVEL=mcd" >> .env
php artisan key:generate
touch database/demo.sqlite && php artisan migrate
php artisan db:seed --class=McdDemoSeeder     # 250 wards + fictional voters in wards 89, 90, 91
php artisan serve
```

Demo logins: `admin` / the `ADMIN_PASSWORD` of `.env` (super admin, All Wards), `ward90` / `ward90@123` (ward 90),
`operator` / `operator@123` (ward 89), `viewer` / `viewer@123` (ward 91), `agent` / `agent@1234` (booth agent, ward 91).

## For developers

* `app/Support/Level.php` — the switch (`Level::mcd()`), super admin rule, settings a ward site fixes.
* `lang/messages/mcd/{code}.json` — ward texts that replace the assembly texts in each language.
* `tests/Feature/McdWardSiteTest.php` — login, per-ward screens, import, super admin, wording.
