#!/usr/bin/env bash
# ==============================================================================
# ORDO JK&C — STANDALONE PRODUCTION DATABASE BACKUP & ISOLATED RESTORE AUDIT
# (STEP 15.34.6 FINAL WRITER ISOLATION & RELEASE 84459447 ALIGNMENT)
# Target Site: ordo.jknc.io
# Server: jkandc (Ubuntu 24.04 LTS)
# Production Active Release: /home/forge/ordo.jknc.io/releases/84459447
# Production Baseline SHA: 9bac901ee6c5abe6891c930dcf1efcd110c8472f
# Database Engine: MySQL 8.4.9 LTS
# Baseline Migration Ledger: 509 entries (Max Batch 137)
# ==============================================================================
set -euo pipefail
umask 077

echo "======================================================================"
echo "ORDO DEALS V2.0.0 STANDALONE DB BACKUP & ISOLATED RESTORE AUDIT (15.27)"
echo "Timestamp: $(date -u +"%Y-%m-%dT%H:%M:%SZ")"
echo "Host: $(hostname) | User: $(whoami)"
echo "======================================================================"

SITE_DIR="${SITE_DIR:-/home/forge/ordo.jknc.io}"
CURRENT_SYMLINK="${SITE_DIR}/current"
SHARED_ENV="${SHARED_ENV:-${SITE_DIR}/.env}"
BACKUP_DIR="${BACKUP_DIR:-/home/forge/ordo-db-backups}"
LOCK_DIR="${LOCK_DIR:-/home/forge/.ordo_locks}"
LOCK_FILE="${LOCK_DIR}/ordo_production_deploy.lock"
EXPECTED_RELEASE_ID="${EXPECTED_RELEASE_ID:-84459447}"
EXPECTED_BASELINE_SHA="${EXPECTED_BASELINE_SHA:-9bac901ee6c5abe6891c930dcf1efcd110c8472f}"
EXPECTED_SOURCE_DB="${EXPECTED_SOURCE_DB:-jknc}"
MIN_FREE_DISK_KB=1572864
MIN_AVAIL_RAM_MB=300

# Resource handles tracked for safe cleanup installed BEFORE provisioning
DB_HOST=""
DB_PORT=""
DB_NAME=""
DB_USER=""
DB_PASS=""
VERIFY_DB=""
VERIFY_USER=""
VERIFY_HOST_GRANT=""
LOCK_ACQUIRED="false"

cleanup_all() {
    local EXIT_CODE=$?
    if [ -n "$DB_HOST" ] && [ -n "$DB_USER" ]; then
        if [ -n "$VERIFY_DB" ] && [[ "$VERIFY_DB" =~ ^ordoverify[a-zA-Z0-9]+$ ]]; then
            echo "Cleaning up disposable verification schema ${VERIFY_DB}..."
            MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -e \
                "DROP DATABASE IF EXISTS \`${VERIFY_DB}\`;" 2>/dev/null || true
        fi
        if [ -n "$VERIFY_USER" ] && [[ "$VERIFY_USER" =~ ^ordov[a-zA-Z0-9]+$ ]] && [ -n "$VERIFY_HOST_GRANT" ]; then
            echo "Cleaning up temporary verification account ${VERIFY_USER}@${VERIFY_HOST_GRANT}..."
            MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -e \
                "DROP USER IF EXISTS '${VERIFY_USER}'@'${VERIFY_HOST_GRANT}'; FLUSH PRIVILEGES;" 2>/dev/null || true
        fi
    fi
    if [ "$LOCK_ACQUIRED" = "true" ]; then
        flock -u 8 2>/dev/null || true
    fi
    exit "$EXIT_CODE"
}
trap cleanup_all EXIT INT TERM

# 1. Enforce mandatory common deployment lock
mkdir -p "$LOCK_DIR"
chmod 700 "$LOCK_DIR"
if ! command -v flock >/dev/null 2>&1; then
    echo "ERROR: Mandatory utility 'flock' is missing from host environment." >&2
    exit 40
fi
exec 8>"$LOCK_FILE"
if ! flock -n 8; then
    echo "ERROR: Another deployment, backup, rehearsal, or rollback operation is currently active." >&2
    exit 40
fi
LOCK_ACQUIRED="true"

# Invalidate any prior backup evidence upfront so failure cannot reuse stale evidence
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
EVIDENCE_FILE="${BACKUP_DIR}/latest_verified_backup.env"
rm -f "$EVIDENCE_FILE"

# 2. Production identity verification
if [ ! -L "$CURRENT_SYMLINK" ]; then
    echo "ERROR: Active current symlink missing at $CURRENT_SYMLINK" >&2
    exit 1
fi

ACTIVE_PHYSICAL=$(readlink -f "$CURRENT_SYMLINK" || true)
if [ "$ACTIVE_PHYSICAL" != "${SITE_DIR}/releases/${EXPECTED_RELEASE_ID}" ]; then
    echo "ERROR: Active release [$ACTIVE_PHYSICAL] does not match expected [${SITE_DIR}/releases/${EXPECTED_RELEASE_ID}]." >&2
    exit 2
fi

ACTIVE_SHA=$(git -C "$ACTIVE_PHYSICAL" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
if [ "$ACTIVE_SHA" != "$EXPECTED_BASELINE_SHA" ]; then
    echo "ERROR: Active commit [$ACTIVE_SHA] does not match expected baseline [$EXPECTED_BASELINE_SHA]." >&2
    exit 3
fi
echo "PRODUCTION_IDENTITY_VERIFIED: Release=$EXPECTED_RELEASE_ID SHA=$ACTIVE_SHA"

# 3. Strict disk and memory capacity gates (never lowered or bypassed)
FREE_DISK_KB=$(df -k "$BACKUP_DIR" | awk 'NR==2 {print $4}')
FREE_DISK_MB=$((FREE_DISK_KB / 1024))
AVAIL_RAM_MB=$(free -m | awk 'NR==2 {print $7}')
echo "RESOURCE_CHECK: Free Disk=${FREE_DISK_MB}MiB (${FREE_DISK_KB}KiB) | Available RAM=${AVAIL_RAM_MB}MiB"

if [ "$FREE_DISK_KB" -lt "$MIN_FREE_DISK_KB" ]; then
    echo "ERROR: Insufficient disk space (${FREE_DISK_MB}MiB < 1536MiB required)." >&2
    exit 4
fi
if [ "$AVAIL_RAM_MB" -lt "$MIN_AVAIL_RAM_MB" ]; then
    echo "ERROR: Insufficient available RAM (${AVAIL_RAM_MB}MiB < ${MIN_AVAIL_RAM_MB}MiB strict safety threshold)." >&2
    exit 44
fi

# 4. Read database configuration securely from shared .env WITHOUT booting production Laravel app
if [ ! -f "$SHARED_ENV" ] || [ ! -r "$SHARED_ENV" ]; then
    echo "ERROR: Shared .env missing or unreadable at $SHARED_ENV" >&2
    exit 5
fi

DB_CONFIG_JSON=$(SHARED_ENV_PATH="$SHARED_ENV" php -r '
    $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) { exit(1); }
    $env = [];
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
        [$k, $v] = explode("=", $trim, 2);
        $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'\''");
    }
    echo json_encode([
        "driver"   => $env["DB_CONNECTION"] ?? "mysql",
        "host"     => $env["DB_HOST"] ?? "127.0.0.1",
        "port"     => (string)($env["DB_PORT"] ?? "3306"),
        "database" => $env["DB_DATABASE"] ?? "",
        "username" => $env["DB_USERNAME"] ?? "",
        "password" => $env["DB_PASSWORD"] ?? "",
    ]);
')

DB_DRIVER=$(printf '%s' "$DB_CONFIG_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["driver"] ?? "";')
DB_HOST=$(printf '%s' "$DB_CONFIG_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["host"] ?? "";')
DB_PORT=$(printf '%s' "$DB_CONFIG_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["port"] ?? "";')
DB_NAME=$(printf '%s' "$DB_CONFIG_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["database"] ?? "";')
DB_USER=$(printf '%s' "$DB_CONFIG_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["username"] ?? "";')
DB_PASS=$(printf '%s' "$DB_CONFIG_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["password"] ?? "";')

if [ "$DB_DRIVER" != "mysql" ] || [ -z "$DB_NAME" ] || [ -z "$DB_USER" ]; then
    echo "ERROR: Invalid MySQL configuration resolved from $SHARED_ENV." >&2
    exit 5
fi
if [ "$DB_NAME" != "$EXPECTED_SOURCE_DB" ]; then
    echo "ERROR: Resolved source database '$DB_NAME' does not match expected '$EXPECTED_SOURCE_DB'." >&2
    exit 20
fi

# 5. Verify MySQL 8.4.x engine and audit source schema objects before dump
MYSQL_VERSION_OUTPUT=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "SELECT VERSION();")
echo "DATABASE_ENGINE_VERIFIED: SourceDB=$DB_NAME Host=$DB_HOST:$DB_PORT MySQL=$MYSQL_VERSION_OUTPUT"
if [[ ! "$MYSQL_VERSION_OUTPUT" =~ ^8\.4\. ]]; then
    echo "ERROR: Unsupported MySQL version '$MYSQL_VERSION_OUTPUT'. MySQL 8.4 LTS required." >&2
    exit 21
fi

SRC_AUDIT=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "
    SELECT
      (SELECT COUNT(*) FROM information_schema.events WHERE event_schema = '${DB_NAME}'),
      (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = '${DB_NAME}'),
      (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = '${DB_NAME}'),
      (SELECT COUNT(*) FROM information_schema.views WHERE table_schema = '${DB_NAME}');
")
PROD_EVENT_COUNT=$(echo "$SRC_AUDIT" | awk '{print $1}')
PROD_ROUTINE_COUNT=$(echo "$SRC_AUDIT" | awk '{print $2}')
PROD_TRIGGER_COUNT=$(echo "$SRC_AUDIT" | awk '{print $3}')
PROD_VIEW_COUNT=$(echo "$SRC_AUDIT" | awk '{print $4}')
echo "SOURCE_OBJECTS_AUDIT: events=$PROD_EVENT_COUNT routines=$PROD_ROUTINE_COUNT triggers=$PROD_TRIGGER_COUNT views=$PROD_VIEW_COUNT"

if [ "$PROD_EVENT_COUNT" -ne 0 ]; then
    echo "ERROR: Production database '${DB_NAME}' has $PROD_EVENT_COUNT scheduled events. Expected 0." >&2
    exit 22
fi

# Deterministic non-PII value-level SHA-256 fingerprint across critical production tables (F05)
compute_critical_value_fingerprint() {
    local host="$1" port="$2" user="$3" pass="$4" schema="$5"
    local u_sha d_sha s_sha p_sha t_sha
    u_sha=$(MYSQL_PWD="$pass" mysql --host="$host" --port="$port" --user="$user" -N -e \
        "SELECT CONCAT_WS('|', id, COALESCE(role,''), COALESCE(is_active,''), COALESCE(created_at,'')) FROM \`${schema}\`.users ORDER BY id;" | sha256sum | awk '{print $1}')
    d_sha=$(MYSQL_PWD="$pass" mysql --host="$host" --port="$port" --user="$user" -N -e \
        "SELECT CONCAT_WS('|', id, COALESCE(contact_id,''), COALESCE(deal_name,''), COALESCE(engagement_type,''), COALESCE(estimated_professional_fee,''), COALESCE(total_estimated_engagement_value,''), COALESCE(created_at,'')) FROM \`${schema}\`.deals ORDER BY id;" | sha256sum | awk '{print $1}')
    s_sha=$(MYSQL_PWD="$pass" mysql --host="$host" --port="$port" --user="$user" -N -e \
        "SELECT CONCAT_WS('|', id, COALESCE(service_id,''), COALESCE(service_name,''), COALESCE(category,''), COALESCE(created_at,'')) FROM \`${schema}\`.services ORDER BY id;" | sha256sum | awk '{print $1}')
    p_sha=$(MYSQL_PWD="$pass" mysql --host="$host" --port="$port" --user="$user" -N -e \
        "SELECT CONCAT_WS('|', id, COALESCE(product_id,''), COALESCE(product_name,''), COALESCE(product_type,''), COALESCE(category,''), COALESCE(created_at,'')) FROM \`${schema}\`.products ORDER BY id;" | sha256sum | awk '{print $1}')
    t_sha=$(MYSQL_PWD="$pass" mysql --host="$host" --port="$port" --user="$user" -N -e \
        "SELECT CONCAT_WS('|', id, COALESCE(transmittal_no,''), COALESCE(transmittal_date,''), COALESCE(mode,''), COALESCE(delivery_type,''), COALESCE(created_at,'')) FROM \`${schema}\`.transmittals ORDER BY id;" | sha256sum | awk '{print $1}')
    echo "users_sha=${u_sha}|deals_core_sha=${d_sha}|services_sha=${s_sha}|products_sha=${p_sha}|transmittals_sha=${t_sha}"
}

# Capture source baseline ledger, count/ID-sum & deterministic value fingerprints before dump
PROD_MIG_COUNT=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "SELECT COUNT(*) FROM \`${DB_NAME}\`.migrations;")
PROD_MAX_BATCH=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "SELECT COALESCE(MAX(batch), 0) FROM \`${DB_NAME}\`.migrations;")
PROD_TABLE_LIST_SHA=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "
    SELECT table_name FROM information_schema.tables WHERE table_schema = '${DB_NAME}' AND table_type='BASE TABLE' ORDER BY table_name;
" | sha256sum | awk '{print $1}')
PROD_TABLE_COUNT=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "
    SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${DB_NAME}' AND table_type='BASE TABLE';
")
PROD_DATA_FINGERPRINT=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "
    SELECT CONCAT(
        'users:', (SELECT COUNT(*) FROM \`${DB_NAME}\`.users), ':', COALESCE((SELECT SUM(id) FROM \`${DB_NAME}\`.users),0),
        '|deals:', (SELECT COUNT(*) FROM \`${DB_NAME}\`.deals), ':', COALESCE((SELECT SUM(id) FROM \`${DB_NAME}\`.deals),0),
        '|services:', (SELECT COUNT(*) FROM \`${DB_NAME}\`.services), ':', COALESCE((SELECT SUM(id) FROM \`${DB_NAME}\`.services),0),
        '|products:', (SELECT COUNT(*) FROM \`${DB_NAME}\`.products), ':', COALESCE((SELECT SUM(id) FROM \`${DB_NAME}\`.products),0),
        '|transmittals:', (SELECT COUNT(*) FROM \`${DB_NAME}\`.transmittals), ':', COALESCE((SELECT SUM(id) FROM \`${DB_NAME}\`.transmittals),0)
    );
")
PROD_VALUE_FINGERPRINT=$(compute_critical_value_fingerprint "$DB_HOST" "$DB_PORT" "$DB_USER" "$DB_PASS" "$DB_NAME")
echo "SOURCE_BASELINE: Tables=$PROD_TABLE_COUNT (ListSHA=$PROD_TABLE_LIST_SHA) Migrations=$PROD_MIG_COUNT MaxBatch=$PROD_MAX_BATCH"
echo "SOURCE_FINGERPRINT: $PROD_DATA_FINGERPRINT"
echo "SOURCE_VALUE_FINGERPRINT (ZERO_PII): $PROD_VALUE_FINGERPRINT"

# 6. Execute production mysqldump with MySQL 8.4 options (original archive preserved unmodified)
TIMESTAMP=$(date -u +"%Y%m%dT%H%M%SZ")
BACKUP_SQL_GZ="${BACKUP_DIR}/ordo-prod-db-pre-deals-${EXPECTED_RELEASE_ID}-${TIMESTAMP}.sql.gz"
BACKUP_SHA_FILE="${BACKUP_SQL_GZ}.sha256"

echo "=== STEP 1: EXECUTING PRODUCTION MYSQLDUMP ==="
echo "Dumping source database '${DB_NAME}' -> ${BACKUP_SQL_GZ}"

MYSQL_PWD="$DB_PASS" mysqldump \
    --host="$DB_HOST" \
    --port="$DB_PORT" \
    --user="$DB_USER" \
    --single-transaction \
    --quick \
    --skip-lock-tables \
    --triggers \
    --routines \
    --events \
    --set-gtid-purged=OFF \
    --no-tablespaces \
    "$DB_NAME" | gzip -c > "$BACKUP_SQL_GZ"

if [ ! -f "$BACKUP_SQL_GZ" ] || [ ! -s "$BACKUP_SQL_GZ" ]; then
    echo "ERROR: Backup dump failed or generated zero bytes." >&2
    exit 6
fi

BACKUP_SIZE_BYTES=$(stat -c%s "$BACKUP_SQL_GZ" 2>/dev/null || stat -f%z "$BACKUP_SQL_GZ" 2>/dev/null || echo "0")
sha256sum "$BACKUP_SQL_GZ" > "$BACKUP_SHA_FILE"
BACKUP_SHA=$(awk '{print $1}' "$BACKUP_SHA_FILE")
echo "BACKUP_SIZE: ${BACKUP_SIZE_BYTES} bytes | BACKUP_SHA256: ${BACKUP_SHA}"

# 7. Pre-import integrity, event, definer, routine/trigger/view, and cross-schema SQL audit
echo "=== STEP 2: PRE-IMPORT ARCHIVE INTEGRITY & SQL SAFETY AUDIT ==="
if ! gunzip -t "$BACKUP_SQL_GZ"; then
    echo "ERROR: Corrupt gzip stream in backup archive: $BACKUP_SQL_GZ" >&2
    exit 7
fi
echo "ARCHIVE_INTEGRITY: Gzip decompression test PASSED."

SQL_AUDIT_REPORT=$(BACKUP_PATH="$BACKUP_SQL_GZ" SRC_DB="$DB_NAME" php -r '
    $gz = gzopen(getenv("BACKUP_PATH"), "rb");
    if (!$gz) { fwrite(STDERR, "Cannot open gzip archive\n"); exit(2); }
    $srcDb = preg_quote(getenv("SRC_DB"), "/");
    $counts = ["events" => 0, "definers" => 0, "triggers" => 0, "routines" => 0, "views" => 0, "cross_schema" => 0];
    while (!gzeof($gz)) {
        $line = gzgets($gz, 65536);
        if ($line === false) break;
        if (preg_match("/\bCREATE\s+(?:\/\*!\d+\s+)?(?:DEFINER\s*=\s*\S+\s+)?EVENT\b/i", $line)) $counts["events"]++;
        if (preg_match("/\bDEFINER\s*=/i", $line)) $counts["definers"]++;
        if (preg_match("/\bCREATE\s+(?:\/\*!\d+\s+)?(?:DEFINER\s*=\s*\S+\s+)?TRIGGER\b/i", $line)) $counts["triggers"]++;
        if (preg_match("/\bCREATE\s+(?:\/\*!\d+\s+)?(?:DEFINER\s*=\s*\S+\s+)?(?:PROCEDURE|FUNCTION)\b/i", $line)) $counts["routines"]++;
        if (preg_match("/\bCREATE\s+(?:OR\s+REPLACE\s+)?(?:ALGORITHM=\S+\s+)?(?:DEFINER\s*=\s*\S+\s+)?(?:SQL\s+SECURITY\s+\S+\s+)?VIEW\b/i", $line)) $counts["views"]++;
        if (preg_match("/(?:^|\s)(?:USE\s+`?" . $srcDb . "`?|CREATE\s+DATABASE\s+[^;]*`?" . $srcDb . "`?|`?" . $srcDb . "`?\.[`a-zA-Z0-9_]+)/i", $line)) {
            if (!preg_match("/^--\s/", ltrim($line))) {
                $counts["cross_schema"]++;
            }
        }
    }
    gzclose($gz);
    echo sprintf(
        "EVENTS=%d|DEFINERS=%d|TRIGGERS=%d|ROUTINES=%d|VIEWS=%d|CROSS_SCHEMA=%d",
        $counts["events"], $counts["definers"], $counts["triggers"],
        $counts["routines"], $counts["views"], $counts["cross_schema"]
    );
')
echo "ARCHIVE_SQL_AUDIT: $SQL_AUDIT_REPORT"

AUD_EVENTS=$(echo "$SQL_AUDIT_REPORT" | awk -F'|' '{print $1}' | cut -d'=' -f2)
AUD_DEFINERS=$(echo "$SQL_AUDIT_REPORT" | awk -F'|' '{print $2}' | cut -d'=' -f2)
AUD_CROSS=$(echo "$SQL_AUDIT_REPORT" | awk -F'|' '{print $6}' | cut -d'=' -f2)

if [ "$AUD_EVENTS" -ne 0 ]; then
    echo "ERROR: Backup archive contains $AUD_EVENTS executable EVENT definition(s). Aborting restore." >&2
    exit 23
fi
if [ "$AUD_CROSS" -ne 0 ]; then
    echo "ERROR: Backup archive contains $AUD_CROSS cross-schema/USE '${DB_NAME}' statement(s). Aborting isolated restore." >&2
    exit 26
fi
if [ "$AUD_DEFINERS" -ne 0 ]; then
    echo "ERROR: Backup archive contains $AUD_DEFINERS DEFINER clause(s) that could fail or escalate under restricted account. Audit required." >&2
    exit 27
fi

# 8. Isolated restoration verification using a WILDCARD-FREE schema & DEDICATED RESTRICTED ACCOUNT
RAND_HEX=$(openssl rand -hex 4 2>/dev/null || printf '%08x' "$((RANDOM * RANDOM))")
COMPACT_TS=$(date -u +"%Y%m%d%H%M%S")
VERIFY_DB="ordoverify${COMPACT_TS}${RAND_HEX}"
VERIFY_USER="ordov${RAND_HEX}"
VERIFY_PASS=$(openssl rand -hex 20 2>/dev/null || printf '%s%s' "$(date +%s%N)" "$$" | sha256sum | head -c 32)
if [ "$DB_HOST" = "127.0.0.1" ] || [ "$DB_HOST" = "localhost" ]; then
    VERIFY_HOST_GRANT="$DB_HOST"
else
    VERIFY_HOST_GRANT="%"
fi

# Strictly forbid SQL grant wildcards ('_' or '%') in schema name
if [[ ! "$VERIFY_DB" =~ ^[a-zA-Z0-9]+$ ]] || [ "$VERIFY_DB" = "$DB_NAME" ]; then
    echo "FATAL: Generated verification schema name '$VERIFY_DB' failed alphanumeric wildcard-free validation." >&2
    exit 8
fi

echo "=== STEP 3: ISOLATED RESTORATION VERIFICATION (RESTRICTED ACCOUNT) ==="
echo "Wildcard-Free Disposable Schema: $VERIFY_DB"
echo "Temporary Restricted Account:    ${VERIFY_USER}@${VERIFY_HOST_GRANT}"

EXISTS_CHECK=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e \
    "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '${VERIFY_DB}';")
if [ "$EXISTS_CHECK" -ne 0 ]; then
    echo "ERROR: Verification schema ${VERIFY_DB} already exists. Refusing to overwrite." >&2
    exit 9
fi

MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -e "
    CREATE DATABASE \`${VERIFY_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE USER '${VERIFY_USER}'@'${VERIFY_HOST_GRANT}' IDENTIFIED BY '${VERIFY_PASS}';
    GRANT ALL PRIVILEGES ON \`${VERIFY_DB}\`.* TO '${VERIFY_USER}'@'${VERIFY_HOST_GRANT}';
    FLUSH PRIVILEGES;
"

# Verify production database access is strictly DENIED for temporary verification user
if MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" -e "USE \`${DB_NAME}\`;" >/dev/null 2>&1; then
    echo "FATAL: Temporary verification user '${VERIFY_USER}' can access production schema '${DB_NAME}'!" >&2
    exit 28
fi
if MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" -e "SELECT 1 FROM \`${DB_NAME}\`.users LIMIT 1;" >/dev/null 2>&1; then
    echo "FATAL: Temporary verification user '${VERIFY_USER}' can read production table '${DB_NAME}.users'!" >&2
    exit 29
fi
echo "ISOLATION_CONFIRMED: Account '${VERIFY_USER}@${VERIFY_HOST_GRANT}' has ZERO access to '${DB_NAME}'."

# Verify runtime identity under restricted account
RUNTIME_ID=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e \
    "SELECT CONCAT(DATABASE(), '|', CURRENT_USER(), '|', VERSION());")
echo "RESTORE_RUNTIME_IDENTITY: $RUNTIME_ID"
RT_DB=$(echo "$RUNTIME_ID" | cut -d'|' -f1)
RT_USR=$(echo "$RUNTIME_ID" | cut -d'|' -f2)
RT_VER=$(echo "$RUNTIME_ID" | cut -d'|' -f3)
if [ "$RT_DB" != "$VERIFY_DB" ] || [[ "$RT_USR" != "${VERIFY_USER}@"* ]] || [[ ! "$RT_VER" =~ ^8\.4\. ]]; then
    echo "FATAL: Restore runtime identity verification failed ($RUNTIME_ID)." >&2
    exit 30
fi

# Restore ORIGINAL UNMODIFIED archive strictly using the restricted account (zero production credential fallback)
echo "Restoring unmodified archive into ${VERIFY_DB} using restricted account ${VERIFY_USER}..."
gunzip -c "$BACKUP_SQL_GZ" | MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB"

# Verify zero events, exact table list parity, exact migration ledger parity, and data fingerprints
RESTORED_EVENT_COUNT=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.events WHERE event_schema = '${VERIFY_DB}';")
if [ "$RESTORED_EVENT_COUNT" -ne 0 ]; then
    echo "ERROR: Restored schema has $RESTORED_EVENT_COUNT scheduled events (expected 0)." >&2
    exit 24
fi

RESTORED_TABLE_COUNT=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${VERIFY_DB}' AND table_type='BASE TABLE';")
RESTORED_TABLE_LIST_SHA=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e \
    "SELECT table_name FROM information_schema.tables WHERE table_schema = '${VERIFY_DB}' AND table_type='BASE TABLE' ORDER BY table_name;" | sha256sum | awk '{print $1}')

echo "RESTORED_TABLES: Count=$RESTORED_TABLE_COUNT (Source: $PROD_TABLE_COUNT) | ListSHA=$RESTORED_TABLE_LIST_SHA"
if [ "$RESTORED_TABLE_COUNT" -ne "$PROD_TABLE_COUNT" ] || [ "$RESTORED_TABLE_LIST_SHA" != "$PROD_TABLE_LIST_SHA" ]; then
    echo "ERROR: Restored table inventory does not match production source!" >&2
    exit 10
fi

RESTORED_MIG_COUNT=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e "SELECT COUNT(*) FROM migrations;")
RESTORED_MAX_BATCH=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e "SELECT COALESCE(MAX(batch),0) FROM migrations;")
echo "RESTORED_LEDGER: Count=$RESTORED_MIG_COUNT (Source: $PROD_MIG_COUNT) | MaxBatch=$RESTORED_MAX_BATCH (Source: $PROD_MAX_BATCH)"

if [ "$RESTORED_MIG_COUNT" -ne "$PROD_MIG_COUNT" ] || [ "$RESTORED_MAX_BATCH" -ne "$PROD_MAX_BATCH" ]; then
    echo "ERROR: Restored migration ledger summary differs from source." >&2
    exit 11
fi

# Bidirectional exact ledger parity (comparison read-only via admin connection on both schemas)
LEDGER_DIFF=$(MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" -N -e "
    (SELECT migration, batch FROM \`${DB_NAME}\`.migrations EXCEPT SELECT migration, batch FROM \`${VERIFY_DB}\`.migrations)
    UNION ALL
    (SELECT migration, batch FROM \`${VERIFY_DB}\`.migrations EXCEPT SELECT migration, batch FROM \`${DB_NAME}\`.migrations);
")
if [ -n "$LEDGER_DIFF" ]; then
    echo "ERROR: Bidirectional migration ledger parity mismatch!" >&2
    exit 25
fi

RESTORED_DATA_FINGERPRINT=$(MYSQL_PWD="$VERIFY_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$VERIFY_USER" "$VERIFY_DB" -N -e "
    SELECT CONCAT(
        'users:', (SELECT COUNT(*) FROM users), ':', COALESCE((SELECT SUM(id) FROM users),0),
        '|deals:', (SELECT COUNT(*) FROM deals), ':', COALESCE((SELECT SUM(id) FROM deals),0),
        '|services:', (SELECT COUNT(*) FROM services), ':', COALESCE((SELECT SUM(id) FROM services),0),
        '|products:', (SELECT COUNT(*) FROM products), ':', COALESCE((SELECT SUM(id) FROM products),0),
        '|transmittals:', (SELECT COUNT(*) FROM transmittals), ':', COALESCE((SELECT SUM(id) FROM transmittals),0)
    );
")
RESTORED_VALUE_FINGERPRINT=$(compute_critical_value_fingerprint "$DB_HOST" "$DB_PORT" "$VERIFY_USER" "$VERIFY_PASS" "$VERIFY_DB")
echo "RESTORED_FINGERPRINT: $RESTORED_DATA_FINGERPRINT"
echo "RESTORED_VALUE_FINGERPRINT (ZERO_PII): $RESTORED_VALUE_FINGERPRINT"
if [ "$RESTORED_DATA_FINGERPRINT" != "$PROD_DATA_FINGERPRINT" ] || [ "$RESTORED_VALUE_FINGERPRINT" != "$PROD_VALUE_FINGERPRINT" ]; then
    echo "ERROR: Restored data or value-level fingerprint does not match source!" >&2
    exit 13
fi

# 9. Record empirically verified backup evidence
cat << EOF > "$EVIDENCE_FILE"
VERIFIED_BACKUP_PATH="${BACKUP_SQL_GZ}"
VERIFIED_BACKUP_SHA="${BACKUP_SHA}"
VERIFIED_BACKUP_BYTES="${BACKUP_SIZE_BYTES}"
VERIFIED_BACKUP_TIMESTAMP="${TIMESTAMP}"
SOURCE_DATABASE="${DB_NAME}"
EXPECTED_RELEASE_ID="${EXPECTED_RELEASE_ID}"
EXPECTED_BASELINE_SHA="${EXPECTED_BASELINE_SHA}"
RESTORE_VERIFIED="true"
RESTORED_MIGRATION_COUNT="${RESTORED_MIG_COUNT}"
RESTORED_MAX_BATCH="${RESTORED_MAX_BATCH}"
RESTORED_TABLE_COUNT="${RESTORED_TABLE_COUNT}"
RESTORED_TABLE_LIST_SHA="${RESTORED_TABLE_LIST_SHA}"
RESTORED_DATA_FINGERPRINT="${RESTORED_DATA_FINGERPRINT}"
RESTORED_VALUE_FINGERPRINT="${RESTORED_VALUE_FINGERPRINT}"
EOF
chmod 600 "$EVIDENCE_FILE"

echo "EVIDENCE_RECORDED: $EVIDENCE_FILE"
echo "======================================================================"
echo "STANDALONE BACKUP & ISOLATED RESTORE AUDIT PASSED (100% VERIFIED)"
echo "Verified File: $BACKUP_SQL_GZ"
echo "SHA-256:       $BACKUP_SHA"
echo "Ledger:        $RESTORED_MIG_COUNT entries (Max Batch $RESTORED_MAX_BATCH)"
echo "Fingerprint:   $RESTORED_DATA_FINGERPRINT"
echo "======================================================================"
exit 0
