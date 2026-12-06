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
