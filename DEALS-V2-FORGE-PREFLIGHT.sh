#!/usr/bin/env bash
# ==============================================================================
# ORDO JK&C — DEALS V2.0.0 PRODUCTION PREFLIGHT VERIFICATION (STEP 15.34.10)
# Target Site: ordo.jknc.io
# Server: jkandc (Ubuntu 24.04 LTS)
# Site Directory: /home/forge/ordo.jknc.io
# Expected Active Release: /home/forge/ordo.jknc.io/releases/84459447
# Expected Active SHA: 9bac901ee6c5abe6891c930dcf1efcd110c8472f
# Target Branch: release/deals-v2.0.0
# Target Candidate SHA: d4b56f5affae47b587c513703208e9645bde9e44
# Target Candidate Tree: 6c85fd7bceffbc5233442825ae8775892e69bea4
# Scope: Read-Only Safety, Resource, Sudo, OCR Config & Ledger Audit
#        (Zero production mutations, zero service restarts, zero secret logs)
# ==============================================================================
# NOTE: Intentionally uses 'set -uo pipefail' (without -e) so a single failing
# probe NEVER prematurely terminates the preflight before printing all gates
# and the authoritative PREFLIGHT AUDIT SUMMARY.
set -uo pipefail
umask 077

echo "======================================================================"
echo "ORDO DEALS V2.0.0 PRODUCTION PREFLIGHT AUDIT STARTING (STEP 15.27)"
echo "Timestamp: $(date -u +"%Y-%m-%dT%H:%M:%SZ")"
echo "Host: $(hostname 2>/dev/null || echo UNKNOWN) | User: $(whoami 2>/dev/null || echo UNKNOWN)"
echo "======================================================================"

PREFLIGHT_FAILURES=0
PREFLIGHT_WARNINGS=0

report_gate() {
    local status="$1"
    local name="$2"
    local details="$3"
    if [ "$status" = "PASS" ]; then
        echo "[PREFLIGHT_PASS] $name: $details"
    elif [ "$status" = "WARN" ]; then
        echo "[PREFLIGHT_WARN] $name: $details"
        PREFLIGHT_WARNINGS=$((PREFLIGHT_WARNINGS + 1))
    else
        echo "[PREFLIGHT_FAIL] $name: $details" >&2
        PREFLIGHT_FAILURES=$((PREFLIGHT_FAILURES + 1))
    fi
}

SITE_DIR="${SITE_DIR:-/home/forge/ordo.jknc.io}"
CANDIDATE_DIR="${CANDIDATE_DIR:-/home/forge/ordo-deals-candidate-bcc2416}"
BACKUP_DIR="${BACKUP_DIR:-/home/forge/ordo-db-backups}"
EXPECTED_PREV_RELEASE="${EXPECTED_PREV_RELEASE:-84459447}"
EXPECTED_PREV_SHA="${EXPECTED_PREV_SHA:-9bac901ee6c5abe6891c930dcf1efcd110c8472f}"
GITLAB_REMOTE="${GITLAB_REMOTE:-https://gitlab.com/corporateUMC/jknc_project.git}"
TARGET_BRANCH="${TARGET_BRANCH:-release/deals-v2.0.0}"
TARGET_SHA="${TARGET_SHA:-d4b56f5affae47b587c513703208e9645bde9e44}"
TARGET_TREE="${TARGET_TREE:-6c85fd7bceffbc5233442825ae8775892e69bea4}"
EXPECTED_FRONTEND_SHA="bd821e3ada760e15fa89978cee5dcc02f3bf49245a4916ee0a7cc7713f849bf3"
MIN_FREE_DISK_KB=1572864
MIN_AVAIL_RAM_MB=300

# 1. User & Site Directory Identity
CURRENT_USER=$(whoami 2>/dev/null || echo "UNKNOWN")
if [ "$CURRENT_USER" = "forge" ]; then
    report_gate "PASS" "USER_IDENTITY" "Running as authorized user 'forge'"
else
    report_gate "FAIL" "USER_IDENTITY" "Expected user 'forge', got '$CURRENT_USER'"
fi

if [ -d "$SITE_DIR" ]; then
    report_gate "PASS" "SITE_DIRECTORY" "Directory exists: $SITE_DIR"
else
    report_gate "FAIL" "SITE_DIRECTORY" "Site directory missing: $SITE_DIR"
fi

# 2. Active Production Release Identity
ACTIVE_SYMLINK="${SITE_DIR}/current"
ACTIVE_PHYSICAL=""
if [ -L "$ACTIVE_SYMLINK" ]; then
    ACTIVE_PHYSICAL=$(readlink -f "$ACTIVE_SYMLINK" 2>/dev/null || echo "")
    if [ "$ACTIVE_PHYSICAL" = "${SITE_DIR}/releases/${EXPECTED_PREV_RELEASE}" ]; then
        report_gate "PASS" "ACTIVE_RELEASE_PATH" "$ACTIVE_PHYSICAL matches expected release $EXPECTED_PREV_RELEASE"
    else
        report_gate "FAIL" "ACTIVE_RELEASE_PATH" "Expected ${SITE_DIR}/releases/${EXPECTED_PREV_RELEASE}, got '${ACTIVE_PHYSICAL:-NONE}'"
    fi
else
    report_gate "FAIL" "ACTIVE_SYMLINK" "Symlink missing at $ACTIVE_SYMLINK"
fi

if [ -n "$ACTIVE_PHYSICAL" ] && [ -d "$ACTIVE_PHYSICAL" ]; then
    ACTIVE_SHA=$(git -C "$ACTIVE_PHYSICAL" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
    if [ "$ACTIVE_SHA" = "$EXPECTED_PREV_SHA" ]; then
        report_gate "PASS" "ACTIVE_COMMIT_SHA" "Active SHA matches expected production baseline ($ACTIVE_SHA)"
    else
        report_gate "FAIL" "ACTIVE_COMMIT_SHA" "Expected $EXPECTED_PREV_SHA, got $ACTIVE_SHA"
    fi
else
    report_gate "FAIL" "ACTIVE_COMMIT_SHA" "Cannot inspect commit SHA because active physical release is unavailable"
fi

# 3. Shared Environment and Storage Verification
SHARED_ENV="${SITE_DIR}/.env"
SHARED_STORAGE="${SITE_DIR}/storage"
if [ -f "$SHARED_ENV" ] && [ -r "$SHARED_ENV" ]; then
    report_gate "PASS" "SHARED_ENV" "Authoritative shared environment readable at $SHARED_ENV"
else
    report_gate "FAIL" "SHARED_ENV" "Shared .env missing or unreadable at $SHARED_ENV"
fi

if [ -d "$SHARED_STORAGE" ] && [ ! -L "$SHARED_STORAGE" ]; then
    report_gate "PASS" "SHARED_STORAGE" "Authoritative shared storage directory verified at $SHARED_STORAGE"
else
    report_gate "FAIL" "SHARED_STORAGE" "Shared storage missing or invalid symlink at $SHARED_STORAGE"
fi

for sub in app app/public framework framework/cache framework/sessions framework/views logs; do
    if [ -d "${SHARED_STORAGE}/${sub}" ]; then
        report_gate "PASS" "STORAGE_SUBDIR" "Storage path verified: ${SHARED_STORAGE}/${sub}"
    else
        report_gate "FAIL" "STORAGE_SUBDIR" "Missing storage subpath: ${SHARED_STORAGE}/${sub}"
    fi
done

# 4. System Resources (Strict Hard Gates — Never Lowered or Bypassed)
FREE_DISK_KB=$(df -k / 2>/dev/null | awk 'NR==2 {print $4}')
DISK_UTIL_PCT=$(df -k / 2>/dev/null | awk 'NR==2 {print $5}' | tr -d '%')
if [[ "${FREE_DISK_KB:-}" =~ ^[0-9]+$ ]]; then
    FREE_DISK_MB=$((FREE_DISK_KB / 1024))
    echo "INFO: Disk / Free: ${FREE_DISK_MB}MiB (${FREE_DISK_KB}KiB), Utilization: ${DISK_UTIL_PCT:-UNKNOWN}%"
    if [ "$FREE_DISK_KB" -lt "$MIN_FREE_DISK_KB" ]; then
        report_gate "FAIL" "DISK_SPACE_CAPACITY" "Available disk space (${FREE_DISK_MB}MiB) is below strict 1536MiB threshold."
    elif [ "$FREE_DISK_KB" -lt 2097152 ]; then
        report_gate "PASS" "DISK_SPACE_CAPACITY" "Disk space adequate: ${FREE_DISK_MB}MiB free (>=1536MiB required, ${DISK_UTIL_PCT:-UNKNOWN}% used)"
    else
        report_gate "PASS" "DISK_SPACE_CAPACITY" "Disk space optimal: ${FREE_DISK_MB}MiB free (${DISK_UTIL_PCT:-UNKNOWN}% used)"
    fi
else
    report_gate "FAIL" "DISK_SPACE_CAPACITY" "Unable to parse free disk space from df -k /"
fi

TOTAL_RAM_MB=$(free -m 2>/dev/null | awk 'NR==2 {print $2}')
AVAIL_RAM_MB=$(free -m 2>/dev/null | awk 'NR==2 {print $7}')
SWAP_TOTAL_MB=$(free -m 2>/dev/null | awk 'NR==3 {print $2}')
SWAP_USED_MB=$(free -m 2>/dev/null | awk 'NR==3 {print $3}')
echo "INFO: Memory Total=${TOTAL_RAM_MB:-UNKNOWN}MiB Available=${AVAIL_RAM_MB:-UNKNOWN}MiB | Swap Used=${SWAP_USED_MB:-0}/${SWAP_TOTAL_MB:-0}MiB"

if [[ "${AVAIL_RAM_MB:-}" =~ ^[0-9]+$ ]]; then
    if [ "$AVAIL_RAM_MB" -lt "$MIN_AVAIL_RAM_MB" ]; then
        report_gate "FAIL" "RAM_AVAILABILITY" "Available RAM (${AVAIL_RAM_MB}MiB) is below strict ${MIN_AVAIL_RAM_MB}MiB safety threshold (Swap: ${SWAP_USED_MB:-0}/${SWAP_TOTAL_MB:-0}MiB). Deployment blocked until RAM headroom is remediated."
    elif [ "$AVAIL_RAM_MB" -lt 512 ]; then
        report_gate "WARN" "RAM_AVAILABILITY" "Moderate available RAM (${AVAIL_RAM_MB}MiB). Pre-built frontend archive avoids npm OOM."
    else
        report_gate "PASS" "RAM_AVAILABILITY" "Available RAM is sufficient (${AVAIL_RAM_MB}MiB)"
    fi
else
    report_gate "FAIL" "RAM_AVAILABILITY" "Unable to parse available RAM from free -m"
fi

# 5. Runtimes & Authorized Forge Service Management Audit (Read-Only)
PHP_CLI=$(php -r 'echo PHP_VERSION;' 2>/dev/null || echo "UNKNOWN")
if [[ "$PHP_CLI" =~ ^8\.5\. ]]; then
    report_gate "PASS" "PHP_RUNTIME" "PHP CLI runtime matches 8.5 series ($PHP_CLI)"
else
    report_gate "WARN" "PHP_RUNTIME" "Expected PHP 8.5.x, detected $PHP_CLI"
fi

# Non-mutating PHP-FPM status check (avoid aborting on non-zero exit code)
FPM_STATUS="UNKNOWN"
if command -v systemctl >/dev/null 2>&1; then
    FPM_STATUS=$(systemctl is-active php8.5-fpm 2>/dev/null || echo "INACTIVE")
elif [ -x /usr/sbin/service ]; then
    if /usr/sbin/service php8.5-fpm status >/dev/null 2>&1; then
        FPM_STATUS="active"
    else
        FPM_STATUS="INACTIVE"
    fi
fi
if [ "$FPM_STATUS" = "active" ]; then
    report_gate "PASS" "PHP_FPM_SERVICE" "php8.5-fpm service is active"
else
    report_gate "FAIL" "PHP_FPM_SERVICE" "php8.5-fpm service status: $FPM_STATUS"
fi

# Non-mutating Nginx status check
NGINX_STATUS="UNKNOWN"
if command -v systemctl >/dev/null 2>&1; then
    NGINX_STATUS=$(systemctl is-active nginx 2>/dev/null || echo "INACTIVE")
elif [ -x /usr/sbin/service ]; then
    if /usr/sbin/service nginx status >/dev/null 2>&1; then
        NGINX_STATUS="active"
    else
        NGINX_STATUS="INACTIVE"
    fi
fi
if [ "$NGINX_STATUS" = "active" ]; then
    report_gate "PASS" "NGINX_SERVICE" "nginx web server service is active"
else
    report_gate "FAIL" "NGINX_SERVICE" "nginx web server status: $NGINX_STATUS"
fi

# Common deployment lock availability probe (non-blocking, immediately released)
LOCK_DIR="${LOCK_DIR:-/home/forge/.ordo_locks}"
LOCK_FILE="${LOCK_DIR}/ordo_production_deploy.lock"
if command -v flock >/dev/null 2>&1; then
    if [ -d "$LOCK_DIR" ] || mkdir -p "$LOCK_DIR" 2>/dev/null; then
        if ( exec 9>"$LOCK_FILE" && flock -n 9 ); then
            report_gate "PASS" "DEPLOYMENT_LOCK_AVAILABILITY" "Common deployment lock available ($LOCK_FILE)"
        else
            report_gate "FAIL" "DEPLOYMENT_LOCK_AVAILABILITY" "Common deployment lock is currently held or unwritable ($LOCK_FILE)"
        fi
    else
        report_gate "FAIL" "DEPLOYMENT_LOCK_AVAILABILITY" "Cannot access or create lock directory $LOCK_DIR"
    fi
else
    report_gate "FAIL" "DEPLOYMENT_LOCK_AVAILABILITY" "Mandatory utility 'flock' is missing"
fi

# Verify explicitly authorized sudo permissions without executing any service changes
SUDO_RULES=$(sudo -n -l 2>/dev/null || echo "")
if [ -n "$SUDO_RULES" ]; then
    if echo "$SUDO_RULES" | grep -q "/usr/sbin/service php8.5-fpm reload"; then
        report_gate "PASS" "SUDO_PHPFPM_RELOAD" "Authorized passwordless rule verified: /usr/sbin/service php8.5-fpm reload"
    else
        report_gate "FAIL" "SUDO_PHPFPM_RELOAD" "Missing authorized sudo rule for /usr/sbin/service php8.5-fpm reload"
    fi

    if echo "$SUDO_RULES" | grep -q "/usr/bin/supervisorctl"; then
        report_gate "PASS" "SUDO_SUPERVISORCTL" "Authorized passwordless supervisorctl rules detected"
    else
        report_gate "WARN" "SUDO_SUPERVISORCTL" "Could not confirm /usr/bin/supervisorctl sudo rules via sudo -n -l"
    fi
else
    report_gate "WARN" "SUDO_AUDIT" "sudo -n -l unavailable or returned empty output (non-fatal if restricted)"
fi

# Inspect running Supervisor programs (read-only)
if [ -x /usr/bin/supervisorctl ]; then
    SUP_STATUS=$(sudo -n /usr/bin/supervisorctl status 2>/dev/null || echo "UNAVAILABLE")
    if [ "$SUP_STATUS" != "UNAVAILABLE" ]; then
        RUNNING_WORKERS=$(echo "$SUP_STATUS" | awk '$2 == "RUNNING" {print $1}' | tr '\n' ',' | sed 's/,$//')
        report_gate "PASS" "SUPERVISOR_AUDIT" "Read-only supervisorctl status accessible (RUNNING: ${RUNNING_WORKERS:-NONE})"
    else
        report_gate "WARN" "SUPERVISOR_AUDIT" "Could not query sudo -n /usr/bin/supervisorctl status"
    fi
fi

# Lightweight frontend runtime presence check (deliberately avoids spawning npm CLI to save ~100MiB RAM)
NODE_BIN=$(command -v node 2>/dev/null || echo "NONE")
report_gate "PASS" "FRONTEND_PREBUILT_MODE" "Pre-built frontend archive mode active (node binary: $NODE_BIN; npm CLI intentionally skipped to preserve RAM)"

# 6. Preserved OCR Executables & Transmittal V2 OCR Configuration Check
TESSERACT_PATH="/home/forge/ocr-bin/tesseract"
POPPLER_PATH="/home/forge/ocr-bin/pdftoppm"

if [ -x "$TESSERACT_PATH" ]; then
    report_gate "PASS" "OCR_TESSERACT" "Preserved Tesseract executable found: $TESSERACT_PATH"
else
    report_gate "FAIL" "OCR_TESSERACT" "Tesseract executable missing or non-executable: $TESSERACT_PATH"
fi

if [ -x "$POPPLER_PATH" ]; then
    report_gate "PASS" "OCR_POPPLER" "Preserved Poppler executable found: $POPPLER_PATH"
else
    report_gate "FAIL" "OCR_POPPLER" "Poppler pdftoppm missing or non-executable: $POPPLER_PATH"
fi
if [ -f "$SHARED_ENV" ] && [ -r "$SHARED_ENV" ]; then
    OCR_CFG_AUDIT=$(SHARED_ENV_PATH="$SHARED_ENV" php -r '
        $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $allowed = [
            "ORDO_TRANSMITTAL_V2_ENABLED",
            "ORDO_TRANSMITTAL_OCR_ENABLED",
            "ORDO_TRANSMITTAL_SMART_UPLOAD_ENABLED",
            "TRANSMITTAL_OCR_BINARY",
            "TRANSMITTAL_OCR_PDF_BINARY",
            "ORDO_TESSERACT_BINARY",
            "ORDO_PDFTOPPM_BINARY",
        ];
        $found = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
            [$k, $v] = explode("=", $trim, 2);
            $k = trim($k);
            if (in_array($k, $allowed, true)) {
                $found[$k] = trim($v, " \t\n\r\0\x0B\"'\''");
            }
        }
        $parts = [];
        foreach ($allowed as $k) {
            $parts[] = $k . "=" . ($found[$k] ?? "UNSET");
        }
        echo implode("|", $parts);
    ' 2>/dev/null || echo "PARSE_ERROR")

    if [[ "$OCR_CFG_AUDIT" == ORDO_TRANSMITTAL_V2_ENABLED=* ]]; then
        report_gate "PASS" "TRANSMITTAL_V2_OCR_CONFIG" "$OCR_CFG_AUDIT"
    else
        report_gate "WARN" "TRANSMITTAL_V2_OCR_CONFIG" "Unable to inspect Transmittal V2 OCR env keys: $OCR_CFG_AUDIT"
    fi
fi

# 7. Lightweight Read-Only MySQL 8.4.9 Audit via PHP PDO (Zero Full Laravel Boot Overhead)
if [ -f "$SHARED_ENV" ] && [ -r "$SHARED_ENV" ]; then
    DB_AUDIT_OUTPUT=$(SHARED_ENV_PATH="$SHARED_ENV" php -r '
        $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $env = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
            [$k, $v] = explode("=", $trim, 2);
            $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'\''");
        }
        $host = $env["DB_HOST"] ?? "127.0.0.1";
        $port = $env["DB_PORT"] ?? "3306";
        $db   = $env["DB_DATABASE"] ?? "";
        $user = $env["DB_USERNAME"] ?? "";
        $pass = $env["DB_PASSWORD"] ?? "";
        if ($db === "" || $user === "") {
            echo "ERROR=Missing DB_DATABASE or DB_USERNAME in .env";
            exit(1);
        }
        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 10,
            ]);
            $mysqlVer = (string)$pdo->query("SELECT VERSION()")->fetchColumn();
            $activeDb = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
            $count    = (int)$pdo->query("SELECT COUNT(*) FROM migrations")->fetchColumn();
            $maxBatch = (int)$pdo->query("SELECT COALESCE(MAX(batch), 0) FROM migrations")->fetchColumn();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM migrations WHERE migration = ?");
            $stmt->execute(["2026_10_17_000001_add_product_catalog_snapshot_and_term_scope_anchors"]);
            $hasCatalog = ((int)$stmt->fetchColumn() > 0) ? "YES" : "NO";
            $stmt->execute(["2026_11_23_000001_add_transmittal_assignment_security"]);
            $hasTrans = ((int)$stmt->fetchColumn() > 0) ? "YES" : "NO";
            $stmt->execute(["2026_09_14_170000_create_messaging_provider_foundation"]);
            $hasMsgMig = ((int)$stmt->fetchColumn() > 0) ? "YES" : "NO";
            $msgTblStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name IN (?,?,?)");
            $msgTblStmt->execute([$activeDb, "messaging_webhook_events", "messaging_provider_peers", "messaging_provider_receipts"]);
            $msgTables = (int)$msgTblStmt->fetchColumn();
            $evStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.events WHERE event_schema = ?");
            $evStmt->execute([$activeDb]);
            $events = (int)$evStmt->fetchColumn();
            echo "COUNT={$count}|MAX_BATCH={$maxBatch}|HAS_CATALOG={$hasCatalog}|HAS_TRANSMITTAL={$hasTrans}|HAS_MSG_MIG={$hasMsgMig}|MSG_TABLES={$msgTables}|EVENTS={$events}|DB={$activeDb}|MYSQL_VER={$mysqlVer}";
        } catch (Throwable $e) {
            echo "ERROR=" . preg_replace("/[\r\n|]+/", " ", $e->getMessage());
            exit(1);
        }
    ' 2>&1)
    DB_EXIT=$?

    if [ "$DB_EXIT" -eq 0 ] && [[ "$DB_AUDIT_OUTPUT" == COUNT=* ]]; then
        MIG_COUNT=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $1}' | cut -d'=' -f2)
        MAX_BATCH=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $2}' | cut -d'=' -f2)
        HAS_CATALOG=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $3}' | cut -d'=' -f2)
        HAS_TRANS=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $4}' | cut -d'=' -f2)
        HAS_MSG_MIG=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $5}' | cut -d'=' -f2)
        MSG_TABLES=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $6}' | cut -d'=' -f2)
        EV_COUNT=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $7}' | cut -d'=' -f2)
        ACTIVE_DB=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $8}' | cut -d'=' -f2)
        MYSQL_VER=$(echo "$DB_AUDIT_OUTPUT" | awk -F'|' '{print $9}' | cut -d'=' -f2)

        if [ "$ACTIVE_DB" = "jknc" ]; then
            report_gate "PASS" "DATABASE_IDENTITY" "Connected to expected production schema: $ACTIVE_DB"
        else
            report_gate "FAIL" "DATABASE_IDENTITY" "Expected database 'jknc', connected to '$ACTIVE_DB'"
        fi

        if [[ "$MYSQL_VER" =~ ^8\.4\. ]]; then
            report_gate "PASS" "MYSQL_SERVER_VERSION" "Connected MySQL server matches 8.4 LTS series: $MYSQL_VER"
        else
            report_gate "FAIL" "MYSQL_SERVER_VERSION" "Expected MySQL 8.4 LTS series, connected to: $MYSQL_VER"
        fi

        if [ "$MIG_COUNT" -eq 509 ]; then
            report_gate "PASS" "MIGRATION_LEDGER_COUNT" "Live production migration count is exactly 509"
        else
            report_gate "FAIL" "MIGRATION_LEDGER_COUNT" "Expected 509 migrations, detected $MIG_COUNT"
        fi

        if [ "$MAX_BATCH" -eq 137 ]; then
            report_gate "PASS" "MIGRATION_BATCH_ALIGNMENT" "Latest live batch is exactly 137"
        else
            report_gate "FAIL" "MIGRATION_BATCH_ALIGNMENT" "Expected batch 137, detected $MAX_BATCH"
        fi

        if [ "$HAS_CATALOG" = "YES" ]; then
            report_gate "PASS" "CATALOG_SNAPSHOT_MIGRATION" "Verified 2026_10_17_000001 is recorded in live ledger"
        else
            report_gate "FAIL" "CATALOG_SNAPSHOT_MIGRATION" "2026_10_17_000001 missing from production ledger"
        fi

        if [ "$HAS_TRANS" = "YES" ]; then
            report_gate "PASS" "TRANSMITTAL_SECURITY_MIGRATION" "Verified 2026_11_23_000001 is recorded in live ledger"
        else
            report_gate "FAIL" "TRANSMITTAL_SECURITY_MIGRATION" "2026_11_23_000001 missing from production ledger"
        fi

        if [ "$HAS_MSG_MIG" = "NO" ] && [ "$MSG_TABLES" -eq 0 ]; then
            report_gate "PASS" "DEFERRED_MESSENGER_STATUS" "Confirmed pre-existing Messenger migration 2026_09_14_170000 remains pending and all 3 Messenger tables are absent"
        else
            report_gate "WARN" "DEFERRED_MESSENGER_STATUS" "Unexpected Messenger state (ledger=${HAS_MSG_MIG}, tables=${MSG_TABLES}); verify scope before deploying"
        fi

        if [ "$EV_COUNT" -eq 0 ]; then
            report_gate "PASS" "SOURCE_SCHEDULED_EVENTS" "Zero scheduled events in database '$ACTIVE_DB'"
        else
            report_gate "FAIL" "SOURCE_SCHEDULED_EVENTS" "Detected $EV_COUNT scheduled events in '$ACTIVE_DB' (expected 0)"
        fi
    else
        report_gate "FAIL" "DATABASE_CONNECTION" "Read-only PDO audit failed (exit=$DB_EXIT): $DB_AUDIT_OUTPUT"
    fi
else
    report_gate "FAIL" "DATABASE_CONNECTION" "Skipped PDO audit because $SHARED_ENV is missing"
fi

# 8. Existing Forge Candidate & Remote GitLab Verification
if [ -d "$CANDIDATE_DIR" ]; then
    CAND_SHA=$(git -C "$CANDIDATE_DIR" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
    CAND_TREE=$(git -C "$CANDIDATE_DIR" rev-parse 'HEAD^{tree}' 2>/dev/null || echo "UNKNOWN")
    if [ "$CAND_SHA" = "$TARGET_SHA" ] && [ "$CAND_TREE" = "$TARGET_TREE" ]; then
        report_gate "PASS" "LOCAL_CANDIDATE_IDENTITY" "Existing candidate $CANDIDATE_DIR matches locked SHA ($CAND_SHA) and tree ($CAND_TREE)"
    else
        report_gate "FAIL" "LOCAL_CANDIDATE_IDENTITY" "Candidate mismatch at $CANDIDATE_DIR: SHA=$CAND_SHA Tree=$CAND_TREE"
    fi
else
    report_gate "WARN" "LOCAL_CANDIDATE_IDENTITY" "Forge candidate directory not found at $CANDIDATE_DIR"
fi

REMOTE_LINE=""
if command -v timeout >/dev/null 2>&1; then
    REMOTE_LINE=$(timeout 20 git ls-remote "$GITLAB_REMOTE" "refs/heads/${TARGET_BRANCH}" 2>/dev/null || echo "")
else
    REMOTE_LINE=$(git ls-remote "$GITLAB_REMOTE" "refs/heads/${TARGET_BRANCH}" 2>/dev/null || echo "")
fi
REMOTE_CHECK=$(echo "$REMOTE_LINE" | awk 'NR==1 {print $1}')
if [ "$REMOTE_CHECK" = "$TARGET_SHA" ]; then
    report_gate "PASS" "REMOTE_COMMIT_ACCESSIBILITY" "GitLab branch $TARGET_BRANCH resolves to approved candidate SHA ($TARGET_SHA)"
else
    report_gate "FAIL" "REMOTE_COMMIT_ACCESSIBILITY" "Expected $TARGET_SHA from $GITLAB_REMOTE, got '${REMOTE_CHECK:-FAILED}'"
fi

# 9. Frontend Build Archive Check
FRONTEND_FOUND="NONE"
for loc in "/home/forge/ordo-build-artifacts/deals-v2-frontend-build-bcc2416.tar.gz" "/home/forge/deals-v2-frontend-build-bcc2416.tar.gz"; do
    if [ -f "$loc" ]; then
        FRONTEND_FOUND="$loc"
        break
    fi
done
if [ "$FRONTEND_FOUND" != "NONE" ]; then
    FSHA=$(sha256sum "$FRONTEND_FOUND" 2>/dev/null | awk '{print $1}')
    if [ "$FSHA" = "$EXPECTED_FRONTEND_SHA" ]; then
        report_gate "PASS" "FRONTEND_ARCHIVE" "Verified frontend archive SHA-256 at $FRONTEND_FOUND"
    else
        report_gate "FAIL" "FRONTEND_ARCHIVE" "Checksum mismatch at $FRONTEND_FOUND (got $FSHA)"
    fi
else
    report_gate "WARN" "FRONTEND_ARCHIVE" "Pre-built frontend archive not yet placed in /home/forge/ or /home/forge/ordo-build-artifacts/"
fi

# 10. Database Backup Repository & Permissions Check
if [ -d "$BACKUP_DIR" ]; then
    BACKUP_DIR_MODE=$(stat -c '%a' "$BACKUP_DIR" 2>/dev/null || echo "UNKNOWN")
    if [ -w "$BACKUP_DIR" ]; then
        report_gate "PASS" "BACKUP_DIR_PERMISSIONS" "Backup destination writable: $BACKUP_DIR (mode: $BACKUP_DIR_MODE)"
    else
        report_gate "FAIL" "BACKUP_DIR_PERMISSIONS" "Backup destination is NOT writable: $BACKUP_DIR (mode: $BACKUP_DIR_MODE)"
    fi
    LATEST_BACKUP=$(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'ordo-prod-db-*.sql.gz' -printf '%T@ %p\n' 2>/dev/null | sort -nr | head -n 1 | awk '{print $2}')
    if [ -n "${LATEST_BACKUP:-}" ] && [ -f "$LATEST_BACKUP" ]; then
        BACKUP_SIZE=$(stat -c%s "$LATEST_BACKUP" 2>/dev/null || stat -f%z "$LATEST_BACKUP" 2>/dev/null || echo "0")
        report_gate "PASS" "DATABASE_BACKUP_AVAILABLE" "Latest backup file: $LATEST_BACKUP (${BACKUP_SIZE} bytes)"
    else
        report_gate "WARN" "DATABASE_BACKUP_AVAILABLE" "No .sql.gz backup found in $BACKUP_DIR. Fresh backup required prior to deployment."
    fi
else
    report_gate "WARN" "DATABASE_BACKUP_DIR" "Backup directory $BACKUP_DIR does not exist yet."
fi

# 12. Read-only system cron & systemd timer writer audit (F10)
SYSTEM_CRON_PATHS=(/etc/crontab /etc/cron.d /etc/cron.hourly /etc/cron.daily /etc/cron.weekly /etc/cron.monthly /var/spool/cron/crontabs)
SYSTEM_CRON_AUDIT=""
SYSTEM_CRON_AUDIT_FAILED=0
SYSTEM_CRON_FILE="${TMPDIR:-/tmp}/ordo_system_cron_audit_$$"
: > "$SYSTEM_CRON_FILE"
for cron_path in "${SYSTEM_CRON_PATHS[@]}"; do
    [ -e "$cron_path" ] || continue
    if [ ! -r "$cron_path" ]; then
        SYSTEM_CRON_AUDIT_FAILED=1
        SYSTEM_CRON_AUDIT="${SYSTEM_CRON_AUDIT} UNREADABLE:${cron_path}"
        continue
    fi
    if [ -d "$cron_path" ]; then
        while IFS= read -r -d '' f; do
            if [ ! -r "$f" ]; then
                SYSTEM_CRON_AUDIT_FAILED=1
                SYSTEM_CRON_AUDIT="${SYSTEM_CRON_AUDIT} UNREADABLE:${f}"
            else
                grep -nHEi 'artisan[[:space:]]+(queue:(work|listen)|schedule:(run|work)|horizon|[^[:space:]]+:[^[:space:]]+)' "$f" >> "$SYSTEM_CRON_FILE" 2>/dev/null || true
            fi
        done < <(find "$cron_path" -maxdepth 1 -type f -print0 2>/dev/null)
    else
        grep -nHEi 'artisan[[:space:]]+(queue:(work|listen)|schedule:(run|work)|horizon|[^[:space:]]+:[^[:space:]]+)' "$cron_path" >> "$SYSTEM_CRON_FILE" 2>/dev/null || true
    fi
done
if command -v systemctl >/dev/null 2>&1; then
    systemctl list-timers --all --no-pager 2>/dev/null | grep -iE 'ordo|jknc|laravel|artisan|queue' >> "$SYSTEM_CRON_FILE" || true
fi
SYSTEM_CRON_AUDIT=$(cat "$SYSTEM_CRON_FILE" 2>/dev/null || true)
rm -f "$SYSTEM_CRON_FILE"
if [ "$SYSTEM_CRON_AUDIT_FAILED" -ne 0 ]; then
    report_gate "FAIL" "SYSTEM_CRON_WRITER_AUDIT" "Cannot read all system cron locations:${SYSTEM_CRON_AUDIT}"
elif [ -n "$SYSTEM_CRON_AUDIT" ]; then
    report_gate "FAIL" "SYSTEM_CRON_WRITER_AUDIT" "Potential scheduled Laravel/ORDO writer(s) found in system cron/timers; suspend under owning service before deployment."
else
    report_gate "PASS" "SYSTEM_CRON_WRITER_AUDIT" "Readable system cron locations and systemd timers contain no Laravel/ORDO scheduled writers."
fi

# 11. Read-Only Crontab Queue Worker (F08) & Authoritative External MySQL Access-Control Audit (F11)
if command -v crontab >/dev/null 2>&1; then
    CRON_AUDIT=$(SITE_DIR_PATH="$SITE_DIR" OWNER_NAME="$CURRENT_USER" php -r '
        $desc = [1 => ["pipe", "w"], 2 => ["pipe", "w"]];
        $proc = proc_open("crontab -l", $desc, $pipes);
        if (!is_resource($proc)) { echo "CRON_STATUS=EXEC_FAIL"; exit(0); }
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) {
            if (stripos($stderr, "no crontab for") !== false) {
                echo "CRON_STATUS=OK|MATCH_COUNT=0|DETAILS=NO_USER_CRONTAB";
            } else {
                echo "CRON_STATUS=INSPECT_ERROR|RC=" . $rc;
            }
            exit(0);
        }
        $out = preg_split("/\r\n|\n|\r/", $stdout);
        $site = getenv("SITE_DIR_PATH");
        $owner = getenv("OWNER_NAME");
        $matches = [];
        foreach ($out as $idx => $line) {
            $trim = trim($line);
            if ($trim === "" || str_starts_with($trim, "#")) continue;
            if ((str_contains($trim, $site) || str_contains($trim, "ordo.jknc.io")) && preg_match("/artisan\s+queue:(?:work|listen)\b/", $trim)) {
                $parts = preg_split("/\s+/", $trim, 6);
                $sched = implode(" ", array_slice($parts, 0, 5));
                $cmd = $parts[5] ?? "";
                preg_match_all("/--[a-zA-Z0-9_-]+(?:=[^\s'\''\"]+)?/", $cmd, $mOpts);
                $opts = implode(" ", $mOpts[0] ?? []);
                $matches[] = "line=" . ($idx + 1) . ";owner=" . $owner . ";schedule=" . $sched . ";path=" . $site . ";options=" . ($opts !== "" ? $opts : "DEFAULT");
            }
        }
        echo "CRON_STATUS=OK|MATCH_COUNT=" . count($matches) . "|DETAILS=" . (count($matches) > 0 ? implode(" || ", $matches) : "NONE");
    ' 2>/dev/null || echo "CRON_STATUS=PARSE_ERROR")
    if [[ "$CRON_AUDIT" == CRON_STATUS=OK* ]]; then
        report_gate "PASS" "CRON_QUEUE_WORKER_AUDIT" "$CRON_AUDIT"
    else
        report_gate "FAIL" "CRON_QUEUE_WORKER_AUDIT" "Crontab inspection failed closed ($CRON_AUDIT)"
    fi
else
    report_gate "FAIL" "CRON_QUEUE_WORKER_AUDIT" "crontab binary not found on host"
fi

if [ -f "$SHARED_ENV" ] && [ -r "$SHARED_ENV" ]; then
    EXT_DB_AUDIT=$(SHARED_ENV_PATH="$SHARED_ENV" php -r '
        $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $env = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
            [$k, $v] = explode("=", $trim, 2);
            $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'\''");
        }
        try {
            $dsn = "mysql:host=" . ($env["DB_HOST"] ?? "127.0.0.1") . ";port=" . ($env["DB_PORT"] ?? "3306") . ";dbname=" . ($env["DB_DATABASE"] ?? "") . ";charset=utf8mb4";
            $pdo = new PDO($dsn, $env["DB_USERNAME"] ?? "", $env["DB_PASSWORD"] ?? "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
            $bind = (string)$pdo->query("SELECT @@bind_address")->fetchColumn();
            $xbind = "DISABLED";
            try { $xbind = (string)$pdo->query("SELECT @@mysqlx_bind_address")->fetchColumn(); } catch (Throwable $e) { $xbind = "DISABLED"; }
            try {
                $rows = $pdo->query("SELECT user, host FROM mysql.user WHERE user NOT LIKE '\''mysql.%'\'' AND host NOT IN ('\''localhost'\'', '\''127.0.0.1'\'', '\''::1'\'')")->fetchAll(PDO::FETCH_NUM);
            } catch (Throwable $e) {
                echo "AUDIT_ERR=UNVERIFIED_MYSQL_USER_PRIVILEGE";
                exit(0);
            }
            $remoteUsers = [];
            foreach ($rows as $r) { $remoteUsers[] = $r[0] . "@" . $r[1]; }
            echo "BIND=" . $bind . "|XBIND=" . $xbind . "|REMOTE_ACCOUNTS=" . (count($remoteUsers) > 0 ? implode(",", $remoteUsers) : "NONE");
        } catch (Throwable $e) {
            echo "AUDIT_ERR=" . preg_replace("/[\r\n|]+/", " ", $e->getMessage());
        }
    ' 2>/dev/null || echo "AUDIT_ERR=EXEC_FAIL")
    if [[ "$EXT_DB_AUDIT" == BIND=* ]] \
        && { [[ "$EXT_DB_AUDIT" == BIND=127.0.0.1\|* ]] || [[ "$EXT_DB_AUDIT" == BIND=::1\|* ]] || [[ "$EXT_DB_AUDIT" == BIND=localhost\|* ]]; } \
        && { [[ "$EXT_DB_AUDIT" == *"|XBIND=127.0.0.1|"* ]] || [[ "$EXT_DB_AUDIT" == *"|XBIND=::1|"* ]] || [[ "$EXT_DB_AUDIT" == *"|XBIND=localhost|"* ]] || [[ "$EXT_DB_AUDIT" == *"|XBIND=DISABLED|"* ]]; } \
        && [[ "$EXT_DB_AUDIT" == *"REMOTE_ACCOUNTS=NONE" ]]; then
        report_gate "PASS" "EXTERNAL_DB_ACCESS_CONTROL" "$EXT_DB_AUDIT (authoritative loopback-only MySQL/X bind and zero remote-host accounts)"
    else
        report_gate "FAIL" "EXTERNAL_DB_ACCESS_CONTROL" "$EXT_DB_AUDIT (F11: Authoritative full-window writer isolation requires loopback-only MySQL/X binding and verified zero remote-host accounts.)"
    fi
fi

echo "======================================================================"
echo "PREFLIGHT AUDIT SUMMARY"
echo "Total Warnings: $PREFLIGHT_WARNINGS"
echo "Total Failures: $PREFLIGHT_FAILURES"
if [ "$PREFLIGHT_FAILURES" -eq 0 ]; then
    echo "OVERALL RESULT: PREFLIGHT PASS"
    exit 0
else
    echo "OVERALL RESULT: PREFLIGHT BLOCKED (Resolve $PREFLIGHT_FAILURES failures before proceeding)" >&2
    exit 1
fi
