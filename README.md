# DHHS Clinical Prediction System

Hospital-readmission decision support: a dependency-free **PHP 8.2+** application (custom DI container, router, DTOs), a
**Python** ML engine (PCA + TruncatedSVD → XGBoost / LightGBM / CatBoost ensemble), and a **PostgreSQL** third-normal-form
warehouse. It ships an AdminLTE-style clinical dashboard, a live notification center, an admin console, 30/60/90-day
readmission windows, and a 29,938-patient synthetic cohort generator.

> **All data is synthetic. This is a decision-support prototype, not a medical device. Do not use it for patient care.**

This page gets you from `git clone` to a running dashboard. Deeper reference material:
[`readme_documentation.md`](readme_documentation.md) (architecture, CLI, API) ·
[`docs/DATA_DICTIONARY.md`](docs/DATA_DICTIONARY.md) · [`teaching_plan_3_weeks.md`](teaching_plan_3_weeks.md) · [`labs/`](labs/)

---

## 1. Get the code

The repository is public, so no account or token is needed to clone it.

```bash
git clone https://github.com/<YOUR_GITHUB_USER>/clinical-prediction-system.git
cd clinical-prediction-system
```

With the GitHub CLI instead: `gh repo clone <YOUR_GITHUB_USER>/clinical-prediction-system`.
(Replace `<YOUR_GITHUB_USER>` with the account that published the repository.)

## 2. What you need

| Component | Requirement | Notes |
|---|---|---|
| PHP | 8.2 or newer (CI uses 8.3) | extensions: `pdo_pgsql`, `curl`, `mbstring`, `json`; `zip` only for `app:archive` |
| PostgreSQL | 14 or newer (compose uses 16) | the schema uses JSONB, GIN indexes, window functions, `FILTER` |
| Python | **3.12 recommended** (used in CI; 3.13 verified locally; the code targets 3.10+) | needs prebuilt wheels for xgboost, lightgbm, catboost; avoid brand-new Python releases |
| Composer | **not required** | a built-in PSR-4 autoloader is used |
| Docker | optional | alternative path, see section 6 |

Disk: about 1.5 GB for the Python virtual environment. Network: only for `pip install` and the optional `external:sync`.

---

## 3. Platform setup

Follow **one** of A, B or C, then continue with section 4 (identical on every platform).

### A. macOS on Apple Silicon (M4 Max)

Everything runs natively on arm64; do not use a Rosetta (x86_64) terminal or Homebrew.

```bash
# Homebrew (skip if installed): https://brew.sh   -> installs to /opt/homebrew on Apple Silicon
brew install git php@8.3 postgresql@16 python@3.12 libomp   # libomp is required by LightGBM / XGBoost

# put PHP and PostgreSQL on PATH (add these two lines to ~/.zshrc as well)
export PATH="/opt/homebrew/opt/php@8.3/bin:/opt/homebrew/opt/postgresql@16/bin:$PATH"

brew services start postgresql@16

# Create the application role and database (your macOS login is the PostgreSQL superuser)
DB_PASS=$(openssl rand -hex 12)
psql postgres -c "CREATE ROLE dhhs_app LOGIN PASSWORD '$DB_PASS';"
psql postgres -c "CREATE DATABASE dhhs_clinical OWNER dhhs_app;"

# Sanity checks
php -v | head -1 && php -m | grep -E "^(pdo_pgsql|curl|mbstring)$"
/opt/homebrew/bin/python3.12 -c "import platform; print(platform.machine())"   # expect: arm64
```

Use `PYTHON=/opt/homebrew/bin/python3.12` in section 4.

### B. Windows 11 + WSL2 (Ubuntu 24.04 LTS)

Work inside the Linux file system (`~`), **not** under `/mnt/c` (slow, and file permissions break).

```bash
sudo apt update
sudo apt install -y git curl openssl php-cli php-pgsql php-curl php-mbstring php-zip \
                    postgresql postgresql-contrib python3 python3-venv python3-pip libgomp1
php -v | head -1        # Ubuntu 24.04 ships PHP 8.3
```

*Ubuntu 22.04 only ships PHP 8.1, which is too old.* Add the Ondřej Surý PHP repository and install `php8.3-cli php8.3-pgsql php8.3-curl php8.3-mbstring php8.3-zip` instead.

```bash
# WSL usually has no systemd service manager running PostgreSQL for you:
sudo service postgresql start        # run this again after every WSL restart

DB_PASS=$(openssl rand -hex 12)
sudo -u postgres psql -c "CREATE ROLE dhhs_app LOGIN PASSWORD '$DB_PASS';"
sudo -u postgres psql -c "CREATE DATABASE dhhs_clinical OWNER dhhs_app;"
```

Use `PYTHON=python3` in section 4. Open the dashboard from your **Windows** browser at `http://localhost:8080`.

### C. Fedora 43

```bash
sudo dnf install -y git openssl php-cli php-pgsql php-mbstring php-pecl-zip \
                    postgresql-server postgresql-contrib libgomp
php -m | grep -E "^(pdo_pgsql|curl|mbstring)$"      # all three must be listed

# Python: Fedora's default Python is very new and may lack wheels for catboost/lightgbm/xgboost.
# Install 3.12 alongside it and use that for the virtual environment.
sudo dnf install -y python3.12

# Initialise and start PostgreSQL
sudo postgresql-setup --initdb
sudo systemctl enable --now postgresql

# Fedora's default pg_hba.conf uses "ident" for TCP logins, which rejects password logins.
# Switch the two 127.0.0.1 / ::1 host lines to scram-sha-256:
sudo sed -i -E 's/^(host\s+all\s+all\s+(127\.0\.0\.1\/32|::1\/128)\s+)ident/\1scram-sha-256/' /var/lib/pgsql/data/pg_hba.conf
sudo systemctl restart postgresql

DB_PASS=$(openssl rand -hex 12)
sudo -u postgres psql -c "CREATE ROLE dhhs_app LOGIN PASSWORD '$DB_PASS';"
sudo -u postgres psql -c "CREATE DATABASE dhhs_clinical OWNER dhhs_app;"
```

Use `PYTHON=python3.12` in section 4. If `php -m` lacks `zip`, only `app:archive` is affected.

---

## 4. Build and run (all platforms)

Run these in the **same terminal** you used above, so `$DB_PASS` is still set (otherwise substitute the password you chose).
`PYTHON` is the interpreter named in your platform section.

```bash
# 1. Python environment
${PYTHON:-python3} -m venv .venv
.venv/bin/python -m pip install --upgrade pip
.venv/bin/python -m pip install -r requirements.txt

# 2. Configuration (never commit .env; it is git-ignored)
cat > .env <<EOF
APP_NAME="DHHS Clinical Prediction System"
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=America/New_York
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=dhhs_clinical
DB_USERNAME=dhhs_app
DB_PASSWORD=$DB_PASS
DB_SCHEMA=public
DB_SSLMODE=prefer
ML_DRIVER=cli
ML_PYTHON_BIN=$(pwd)/.venv/bin/python3
ML_TIMEOUT_SECONDS=90
API_AUTH_KEY=
EXTERNAL_DATA_ENABLED=true
EOF

# 3. Database: schema, then the committed cohort (≈19.7k patients, 29k admissions)
php bin/console.php db:ping          # PostgreSQL connection OK
php bin/console.php db:migrate       # 3NF schema applied successfully.
php bin/console.php db:seed          # patients_upserted / admissions_upserted / diagnoses_upserted

# 4. Train the model (the trained bundle is git-ignored, so every checkout trains its own; ~15 s to a few minutes)
php bin/console.php ml:train
php bin/console.php ml:health        # ML Engine HEALTHY
php bin/console.php predict:e2e      # insert → score → audit-log round trip

# 5. Run the application
php -S 127.0.0.1:8080 -t public
```

Open **http://127.0.0.1:8080** (dashboard) and **http://127.0.0.1:8080/admin** (admin console).

> Start the server exactly as shown: `-t public` with **no** router script. Passing `public/index.php` as a router makes the
> server answer CSS/JS requests with the API's JSON 404, and the page loads unstyled.

### Verify the installation

| Check | Command | Expected |
|---|---|---|
| Health | `curl -s localhost:8080/api/health` | `"status":"ok"`, `"postgres_database":"connected"` |
| PHP tests | `php tests/run_tests.php` | `36 passed, 0 failed` |
| Python tests | `.venv/bin/python -m pytest -q tests` | `9 passed` |
| Model quality | `grep roc_auc data/model_evaluation.json` | ROC-AUC values around **0.73** (exact digits vary slightly with library versions) |
| Admin | open `/admin` | system overview (allowed on loopback while `APP_ENV=local` and no key is set) |

The dashboard will show two warnings by design: the CMS benchmark data has not been loaded, and the stored 30-day outcome
flags disagree with the admission timeline (a documented property of the synthetic data). Neither is an installation fault.

### Optional steps

```bash
php bin/console.php external:sync            # download public CMS/CDC benchmarks (the only command that uses the network)
.venv/bin/python ml/generate_dictionary_cohort.py   # regenerate the 29,938-patient data-dictionary cohort -> data/dictionary_cohort/
php bin/console.php ml:generate 29000        # regenerate the original training cohort (overwrites data/*.csv; then re-run db:seed and ml:train)
```

To protect the admin console and write endpoints, set a long random `API_AUTH_KEY` in `.env` (`openssl rand -hex 32`) and restart.
With a key set you sign in at `/admin`; without one, `/admin` opens only when `APP_ENV=local` and the request comes from the same machine.

---

## 5. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `PostgreSQL connection FAILED` | Server not running (`brew services list` / `sudo service postgresql start` / `systemctl status postgresql`), wrong `DB_PORT` (default is **5432**; the sample `.env.example` uses 5433), or wrong password. |
| `password authentication failed` on Fedora | `pg_hba.conf` still uses `ident`; apply the `sed` in section 3C and restart PostgreSQL. |
| `permission denied for schema public` | The database was not created with `OWNER dhhs_app` (PostgreSQL 15+). Run `ALTER DATABASE dhhs_clinical OWNER TO dhhs_app;` and `ALTER SCHEMA public OWNER TO dhhs_app;` as the superuser. |
| `could not find driver` (PDO) | `pdo_pgsql` missing: `brew install php@8.3` (included) · `apt install php-pgsql` · `dnf install php-pgsql`. Check with `php -m`. |
| `ML Engine DEGRADED` / `Configured Python binary is not executable` | `ML_PYTHON_BIN` must be the **absolute** path to `.venv/bin/python3` (the `cat > .env` block does this for you). |
| LightGBM/XGBoost `libomp` or `libgomp` error | macOS: `brew install libomp`. Ubuntu: `sudo apt install libgomp1`. Fedora: `sudo dnf install libgomp`. |
| `pip` cannot find catboost / lightgbm wheels | Python is too new. Create the venv with Python 3.12 (`python3.12 -m venv .venv`). |
| Dashboard loads without styling | The server was started with a router script. Use `php -S 127.0.0.1:8080 -t public`. |
| `/admin` shows "disabled" | You are not on loopback (some WSL/VM setups present a different source address), or `APP_ENV` is not `local`. Set `API_AUTH_KEY` and sign in. |
| WSL: nothing works after a reboot | Re-run `sudo service postgresql start`. |
| Port 8080 already in use | Use another port: `php -S 127.0.0.1:8090 -t public`. |

---

## 6. Docker alternative

```bash
cp .env.example .env            # set DB_PASSWORD and, for anything shared, API_AUTH_KEY
docker compose up -d --build    # PostgreSQL 16 + PHP-FPM + Nginx on http://127.0.0.1:8080
docker compose exec php-fpm php bin/console.php db:seed
docker compose exec php-fpm php bin/console.php ml:train
```

`.dockerignore` keeps `.env`, `.venv`, `.pgdata` and logs out of the image. See `readme_documentation.md` for the FastAPI sidecar profile.

---

## 7. Verification status of these instructions

* **Verified:** the whole of section 4 was executed from a **fresh `git clone`** on Windows 11 (PHP 8.4, PostgreSQL 17, Python 3.13) against an isolated
  schema: migrate → seed (19,720 patients / 29,000 admissions / 80,413 diagnoses) → train (13 s) → end-to-end prediction → 36 PHP tests →
  dashboard, `/admin`, `/api/health` and CSS all served correctly.
* **Not executed on macOS, WSL Ubuntu or Fedora.** The package names and service commands in section 3 follow each platform's standard tooling,
  but they were not run on those systems. The least certain items are the Fedora 43 package names (`php-pecl-zip`, `python3.12`) and the
  `pg_hba.conf` edit. If a command fails, the troubleshooting table covers the usual causes; please report corrections.

## License and data

No license file is included yet; add one before accepting contributions. All patient records are generated by this repository's scripts.
