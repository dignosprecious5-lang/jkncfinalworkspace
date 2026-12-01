#!/usr/bin/env bash
# ==============================================================================
# ORDO JK&C — ISOLATED MYSQL 8.4 MIGRATION REHEARSAL FOR DEALS V2.0.0
# (STEP 15.27 CONSOLIDATED SAFETY REMEDIATION)
# Target Site: ordo.jknc.io
# Server: jkandc (Ubuntu 24.04 LTS)
# Database Engine: MySQL 8.4.9 LTS
# Required Candidate SHA: d4b56f5affae47b587c513703208e9645bde9e44
# Required Candidate Tree: 6c85fd7bceffbc5233442825ae8775892e69bea4
# Approved Scope: Explicit 18 Deals V2 migrations (hash & order validated)
# Deferred Scope: 1 pre-existing pending Messenger migration
#                 (2026_09_14_170000_create_messaging_provider_foundation)
# Conditional Ledger Target: 509 + 18 = 527 entries (dynamic batch verification)
# ==============================================================================
set -euo pipefail
umask 077

echo "======================================================================"
echo "ORDO DEALS V2.0.0 ISOLATED MYSQL 8.4 MIGRATION REHEARSAL (STEP 15.27)"
echo "Timestamp: $(date -u +"%Y-%m-%dT%H:%M:%SZ")"
echo "Host: $(hostname) | User: $(whoami)"
echo "======================================================================"

SITE_DIR="${SITE_DIR:-/home/forge/ordo.jknc.io}"
SHARED_ENV="${SHARED_ENV:-${SITE_DIR}/.env}"
BACKUP_DIR="${BACKUP_DIR:-/home/forge/ordo-db-backups}"
BACKUP_EVIDENCE_FILE="${BACKUP_DIR}/latest_verified_backup.env"
LOCK_DIR="${LOCK_DIR:-/home/forge/.ordo_locks}"
LOCK_FILE="${LOCK_DIR}/ordo_production_deploy.lock"
EXPECTED_CANDIDATE_SHA="d4b56f5affae47b587c513703208e9645bde9e44"
EXPECTED_CANDIDATE_TREE="6c85fd7bceffbc5233442825ae8775892e69bea4"
EXPECTED_BASELINE_RELEASE="${EXPECTED_BASELINE_RELEASE:-84459447}"
EXPECTED_BASELINE_SHA="9bac901ee6c5abe6891c930dcf1efcd110c8472f"
EXPECTED_SOURCE_DB="${EXPECTED_SOURCE_DB:-jknc}"
MIN_FREE_DISK_KB=1572864
MIN_AVAIL_RAM_MB=300

# Explicit 18 Approved Deals V2 Migrations in exact chronological execution order (NAME|SHA256)
APPROVED_18_MANIFEST=(
    "2026_08_25_091128_create_proposals_table|749c44a457599484e25e566f5a464ffb3233795940fd475b4b8bd1f69d793719"
    "2026_10_01_134646_add_deal_stage_tracking_fields|90684192730fb18f49a9fd676742c1f017b53642e7218b51fc5db3b1a21aa33f"
    "2026_10_01_160000_upgrade_deals_module_schema|d99f5aab9b410f81fab08b8f2f77c32616086ad263233804bdf9bd76abf5fcd7"
    "2026_10_07_151600_add_negotiation_and_proposal_fields_to_deals_table|fbc49b2744003eef59f29229b7b061f9d4fbc7f0672f8824661a9b5d0d707e0e"
    "2026_10_07_153800_add_account_id_to_deals_table|22b385ad16b4b86f57e8473a4b0ee20a68f47efc56d5910b7b5f2c110812263a"
    "2026_10_07_154100_add_company_id_to_deals_table|89f7135f9b1ef45f6857524d2b2ec98b9572aae8f3d807505db5e495306de5df"
    "2026_10_07_160500_add_quick_purchase_fields_to_deals_table|ea872f09226a6cfd5a60b732fb48389c5e0348ea2eba7c5159c3fdacb172dbe7"
    "2026_10_08_150000_add_user_assignment_fields_to_deals_table|166dc8f97c82268d3b13384f9619cddd9c418d18fa5fbaa6937cdbb29a064fba"
    "2026_10_08_154500_add_assigned_by_and_at_to_deals_table|94694b235397c2646ba643f32395fe863bd22a322735fbf5240402d8334ed6b2"
    "2026_10_08_161500_add_start_batches_to_deals_table|e193e7f09f60f1bcdea6bcc201ec4c4900ce851a562dcd8dc645a3df9f551d30"
    "2026_10_12_142000_make_deal_qualification_result_nullable|488c0bda019c5efb27c7a7cf426366c6c360a8a7b6509a36ebe493210716942d"
    "2026_10_13_000001_add_deal_proposal_versions|78cbc3d29b6689c82cd18b65790fc596513cec62a817e1b4285cb03e3e4f0f8a"
    "2026_10_13_000002_add_line_item_responses_to_deal_proposals|4e68a5ad66d3318c9f27801618aa6b65ce6256ce0dcf77ac9e1b8e612784eb7a"
    "2026_10_14_000001_add_casa_stage_to_deals_table|81435cf5d99e1feaa6800a8e07cc43893c9f3ea72d26b92b09b3d86cd4a0ac2b"
    "2026_10_15_000001_add_client_kyc_requirements_to_deals_table|0ff36949a5adea4a2825b6ab10cdd202a2b68ab20dd16dc0d035976cdb0a614b"
    "2026_10_18_000001_create_deal_finance_documents_table|008c697b7aec60ad08be0d7f397a254f92333f19629f7ed75d452855f9dda339"
    "2026_10_19_000001_create_deal_payment_allocations_table|2783c08db4dd9ecee4fc46a01b99e8a2d0acddaa68e85fcfd57e11a6b9409ab7"
    "2026_10_19_000002_add_proposal_decision_submission_fields|ba362200283776197871327e01a6f31ab857e2c0157787956f3f323c42e96eed"
)
DEFERRED_MESSENGER_MIGRATION="2026_09_14_170000_create_messaging_provider_foundation"
DEFERRED_MESSENGER_SHA="1d44416e08cfa96552e29025ce6a3ec471c4bbeddcbb0a4c30677fb0107c514e"

# Tracked temporary resources for cleanup handler installed BEFORE provisioning
PROD_DB_HOST=""
PROD_DB_PORT=""
PROD_DB_NAME=""
PROD_DB_USER=""
PROD_DB_PASS=""
REHEARSAL_DB=""
REHEARSAL_DB_USER=""
REHEARSAL_HOST_GRANT=""
REHEARSAL_RUNTIME_DIR=""
CANDIDATE_DIR=""
CREATED_CAND_ENV="false"
LOCK_ACQUIRED="false"

cleanup_rehearsal() {
    local EXIT_CODE=$?
    echo "Cleaning up isolated rehearsal artifacts..."
    if [ -n "$PROD_DB_HOST" ] && [ -n "$PROD_DB_USER" ]; then
        if [ -n "$REHEARSAL_DB" ] && [[ "$REHEARSAL_DB" =~ ^ordoreh[a-zA-Z0-9]+$ ]]; then
            MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -e \
                "DROP DATABASE IF EXISTS \`${REHEARSAL_DB}\`;" 2>/dev/null || true
        fi
        if [ -n "$REHEARSAL_DB_USER" ] && [[ "$REHEARSAL_DB_USER" =~ ^ordoreh[a-zA-Z0-9]+$ ]] && [ -n "$REHEARSAL_HOST_GRANT" ]; then
            MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -e \
                "DROP USER IF EXISTS '${REHEARSAL_DB_USER}'@'${REHEARSAL_HOST_GRANT}'; FLUSH PRIVILEGES;" 2>/dev/null || true
        fi
    fi
    if [ -n "$REHEARSAL_RUNTIME_DIR" ] && [ -d "$REHEARSAL_RUNTIME_DIR" ]; then
        rm -rf "$REHEARSAL_RUNTIME_DIR" 2>/dev/null || true
    fi
    if [ "$CREATED_CAND_ENV" = "true" ] && [ -n "$CANDIDATE_DIR" ]; then
        rm -f "${CANDIDATE_DIR}/.env.isolated_rehearsal" "${CANDIDATE_DIR}/.env" 2>/dev/null || true
    fi
    if [ "$LOCK_ACQUIRED" = "true" ]; then
        flock -u 8 2>/dev/null || true
    fi
    exit "$EXIT_CODE"
}
trap cleanup_rehearsal EXIT INT TERM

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

# 2. Invalidate prior rehearsal/compatibility evidence upfront so failures cannot reuse stale evidence
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
REHEARSAL_EVIDENCE_FILE="${BACKUP_DIR}/rehearsal_evidence_${EXPECTED_CANDIDATE_SHA}.env"
COMPATIBILITY_EVIDENCE_FILE="${BACKUP_DIR}/rehearsal_compatibility_${EXPECTED_CANDIDATE_SHA}.env"
LATEST_REHEARSAL_LINK="${BACKUP_DIR}/latest_rehearsal_evidence.env"
rm -f "$REHEARSAL_EVIDENCE_FILE" "$COMPATIBILITY_EVIDENCE_FILE" "$LATEST_REHEARSAL_LINK"

# 3. Strict resource headroom gates (never lowered or bypassed)
FREE_DISK_KB=$(df -k / | awk 'NR==2 {print $4}')
FREE_DISK_MB=$((FREE_DISK_KB / 1024))
AVAIL_RAM_MB=$(free -m | awk 'NR==2 {print $7}')
echo "RESOURCE_CHECK: Free Disk=${FREE_DISK_MB}MiB | Available RAM=${AVAIL_RAM_MB}MiB"
if [ "$FREE_DISK_KB" -lt "$MIN_FREE_DISK_KB" ]; then
    echo "ERROR: Insufficient disk space (${FREE_DISK_MB}MiB < 1536MiB required)." >&2
    exit 43
fi
if [ "$AVAIL_RAM_MB" -lt "$MIN_AVAIL_RAM_MB" ]; then
    echo "ERROR: Insufficient available RAM (${AVAIL_RAM_MB}MiB < ${MIN_AVAIL_RAM_MB}MiB strict safety threshold)." >&2
    exit 44
fi

# 4. Strict separate candidate directory validation (no fallback to current production)
CANDIDATE_DIR="${1:-}"
if [ -z "$CANDIDATE_DIR" ] || [ ! -d "$CANDIDATE_DIR" ]; then
    echo "ERROR: You must explicitly specify a separate candidate release directory." >&2
    echo "Usage: $0 /home/forge/ordo-deals-candidate-bcc2416" >&2
    exit 1
fi

ACTIVE_PHYSICAL=$(readlink -f "${SITE_DIR}/current" 2>/dev/null || echo "")
RESOLVED_CANDIDATE=$(readlink -f "$CANDIDATE_DIR")
if [ "$RESOLVED_CANDIDATE" = "$ACTIVE_PHYSICAL" ] || [ "$RESOLVED_CANDIDATE" = "${SITE_DIR}/current" ]; then
    echo "ERROR: Fallback to active production release is forbidden." >&2
    exit 2
fi

if [ "$ACTIVE_PHYSICAL" != "${SITE_DIR}/releases/${EXPECTED_BASELINE_RELEASE}" ]; then
    echo "ERROR: Active production release [$ACTIVE_PHYSICAL] does not match expected baseline [${SITE_DIR}/releases/${EXPECTED_BASELINE_RELEASE}]." >&2
    exit 31
fi
ACTIVE_BASELINE_SHA=$(git -C "$ACTIVE_PHYSICAL" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
if [ "$ACTIVE_BASELINE_SHA" != "$EXPECTED_BASELINE_SHA" ]; then
    echo "ERROR: Active production commit [$ACTIVE_BASELINE_SHA] does not match baseline [$EXPECTED_BASELINE_SHA]." >&2
    exit 32
fi

ACTUAL_CANDIDATE_SHA=$(git -C "$CANDIDATE_DIR" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
ACTUAL_CANDIDATE_TREE=$(git -C "$CANDIDATE_DIR" rev-parse 'HEAD^{tree}' 2>/dev/null || echo "UNKNOWN")
if [ "$ACTUAL_CANDIDATE_SHA" != "$EXPECTED_CANDIDATE_SHA" ]; then
    echo "ERROR: Candidate SHA [$ACTUAL_CANDIDATE_SHA] != locked [$EXPECTED_CANDIDATE_SHA]." >&2
    exit 3
fi
if [ "$ACTUAL_CANDIDATE_TREE" != "$EXPECTED_CANDIDATE_TREE" ]; then
    echo "ERROR: Candidate Git tree [$ACTUAL_CANDIDATE_TREE] != locked [$EXPECTED_CANDIDATE_TREE]." >&2
    exit 4
fi
echo "CANDIDATE_VERIFIED: Path=$CANDIDATE_DIR SHA=$ACTUAL_CANDIDATE_SHA Tree=$ACTUAL_CANDIDATE_TREE"

# 5. Validate exact 18 approved Deals migration files + 1 deferred Messenger file hashes & order
echo "=== STEP 1: VALIDATING ALLOWLISTED 18 DEALS MIGRATIONS & 1 DEFERRED MESSENGER MIGRATION ==="
MIGRATION_PATHS_ARGS=()
APPROVED_NAMES=()
PREV_NAME=""
for entry in "${APPROVED_18_MANIFEST[@]}"; do
    MIG_NAME="${entry%%|*}"
    MIG_EXP_SHA="${entry##*|}"
    MIG_FILE="${CANDIDATE_DIR}/database/migrations/${MIG_NAME}.php"
    if [ ! -f "$MIG_FILE" ]; then
        echo "ERROR: Approved migration file missing: $MIG_FILE" >&2
        exit 33
    fi
    ACTUAL_SHA=$(sha256sum "$MIG_FILE" | awk '{print $1}')
    if [ "$ACTUAL_SHA" != "$MIG_EXP_SHA" ]; then
        echo "ERROR: Migration SHA-256 mismatch for $MIG_NAME (actual=$ACTUAL_SHA expected=$MIG_EXP_SHA)." >&2
        exit 34
    fi
    if [ -n "$PREV_NAME" ] && [[ ! "$MIG_NAME" > "$PREV_NAME" ]]; then
        echo "ERROR: Migration execution order violated: $MIG_NAME is not strictly after $PREV_NAME." >&2
        exit 35
    fi
    PREV_NAME="$MIG_NAME"
    APPROVED_NAMES+=("$MIG_NAME")
    MIGRATION_PATHS_ARGS+=(--path="database/migrations/${MIG_NAME}.php")
done

DEFERRED_FILE="${CANDIDATE_DIR}/database/migrations/${DEFERRED_MESSENGER_MIGRATION}.php"
if [ ! -f "$DEFERRED_FILE" ]; then
    echo "ERROR: Deferred Messenger migration file missing (must be retained): $DEFERRED_FILE" >&2
    exit 36
fi
ACTUAL_DEF_SHA=$(sha256sum "$DEFERRED_FILE" | awk '{print $1}')
if [ "$ACTUAL_DEF_SHA" != "$DEFERRED_MESSENGER_SHA" ]; then
    echo "ERROR: Deferred Messenger migration SHA-256 mismatch (actual=$ACTUAL_DEF_SHA expected=$DEFERRED_MESSENGER_SHA)." >&2
    exit 37
fi
echo "ALLOWLIST_MANIFEST_VERIFIED: 18 approved Deals migrations + 1 deferred Messenger migration verified by SHA-256 and chronological order."

# 6. Require checksum-verified backup evidence file
if [ ! -f "$BACKUP_EVIDENCE_FILE" ]; then
    echo "ERROR: Verified backup evidence missing at $BACKUP_EVIDENCE_FILE. Run DEALS-V2-FORGE-STANDALONE-BACKUP.sh first." >&2
    exit 5
fi
# shellcheck disable=SC1090
source "$BACKUP_EVIDENCE_FILE"
if [ "${RESTORE_VERIFIED:-false}" != "true" ] || [ -z "${VERIFIED_BACKUP_PATH:-}" ] || [ ! -f "$VERIFIED_BACKUP_PATH" ]; then
    echo "ERROR: Backup evidence invalid or archive missing (${VERIFIED_BACKUP_PATH:-NONE})." >&2
    exit 6
fi
CURRENT_BACKUP_SHA=$(sha256sum "$VERIFIED_BACKUP_PATH" | awk '{print $1}')
if [ "$CURRENT_BACKUP_SHA" != "${VERIFIED_BACKUP_SHA:-}" ]; then
    echo "ERROR: Backup SHA-256 mismatch ($CURRENT_BACKUP_SHA != ${VERIFIED_BACKUP_SHA:-NONE})." >&2
    exit 7
fi
echo "VERIFIED_BACKUP_CONFIRMED: $VERIFIED_BACKUP_PATH (SHA-256: $CURRENT_BACKUP_SHA)"

# 7. Parse shared .env securely WITHOUT booting production Laravel app against production resources
if [ ! -f "$SHARED_ENV" ] || [ ! -r "$SHARED_ENV" ]; then
    echo "ERROR: Shared .env missing or unreadable at $SHARED_ENV" >&2
    exit 38
fi
ENV_PARSED_JSON=$(SHARED_ENV_PATH="$SHARED_ENV" php -r '
    $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) exit(1);
    $env = [];
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
        [$k, $v] = explode("=", $trim, 2);
        $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'\''");
    }
    echo json_encode([
        "host"     => $env["DB_HOST"] ?? "127.0.0.1",
        "port"     => (string)($env["DB_PORT"] ?? "3306"),
        "database" => $env["DB_DATABASE"] ?? "",
        "username" => $env["DB_USERNAME"] ?? "",
        "password" => $env["DB_PASSWORD"] ?? "",
        "app_key"  => $env["APP_KEY"] ?? "",
    ]);
')
PROD_DB_HOST=$(printf '%s' "$ENV_PARSED_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["host"] ?? "";')
PROD_DB_PORT=$(printf '%s' "$ENV_PARSED_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["port"] ?? "";')
PROD_DB_NAME=$(printf '%s' "$ENV_PARSED_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["database"] ?? "";')
PROD_DB_USER=$(printf '%s' "$ENV_PARSED_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["username"] ?? "";')
PROD_DB_PASS=$(printf '%s' "$ENV_PARSED_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["password"] ?? "";')
SHARED_APP_KEY=$(printf '%s' "$ENV_PARSED_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["app_key"] ?? "";')

if [ "$PROD_DB_NAME" != "$EXPECTED_SOURCE_DB" ] || [ -z "$SHARED_APP_KEY" ]; then
    echo "ERROR: Invalid .env DB_DATABASE ('$PROD_DB_NAME') or missing APP_KEY." >&2
    exit 39
fi

# Capture live production pre-rehearsal ledger fingerprint (read-only) to prove production untouched afterwards
PROD_PRE_LEDGER_SHA=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT CONCAT(id,':',migration,':',batch) FROM \`${PROD_DB_NAME}\`.migrations ORDER BY id;" | sha256sum | awk '{print $1}')
PROD_PRE_MIG_COUNT=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.migrations;")
echo "PRODUCTION_PRE_STATE: DB=$PROD_DB_NAME Migrations=$PROD_PRE_MIG_COUNT LedgerSHA=$PROD_PRE_LEDGER_SHA"

# 8. Pre-import SQL safety audit of original unmodified backup archive
SQL_AUDIT_REPORT=$(BACKUP_PATH="$VERIFIED_BACKUP_PATH" SRC_DB="$PROD_DB_NAME" php -r '
    $gz = gzopen(getenv("BACKUP_PATH"), "rb");
    if (!$gz) exit(2);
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
            if (!preg_match("/^--\s/", ltrim($line))) $counts["cross_schema"]++;
        }
    }
    gzclose($gz);
    echo sprintf(
        "EVENTS=%d|DEFINERS=%d|TRIGGERS=%d|ROUTINES=%d|VIEWS=%d|CROSS_SCHEMA=%d",
        $counts["events"], $counts["definers"], $counts["triggers"],
        $counts["routines"], $counts["views"], $counts["cross_schema"]
    );
')
echo "BACKUP_SQL_AUDIT: $SQL_AUDIT_REPORT"
AUD_EVENTS=$(echo "$SQL_AUDIT_REPORT" | awk -F'|' '{print $1}' | cut -d'=' -f2)
AUD_DEFINERS=$(echo "$SQL_AUDIT_REPORT" | awk -F'|' '{print $2}' | cut -d'=' -f2)
AUD_CROSS=$(echo "$SQL_AUDIT_REPORT" | awk -F'|' '{print $6}' | cut -d'=' -f2)
if [ "$AUD_EVENTS" -ne 0 ] || [ "$AUD_DEFINERS" -ne 0 ] || [ "$AUD_CROSS" -ne 0 ]; then
    echo "ERROR: Pre-import SQL audit failed (events=$AUD_EVENTS definers=$AUD_DEFINERS cross_schema=$AUD_CROSS)." >&2
    exit 21
fi

# 9. Provision wildcard-free disposable rehearsal schema and restricted temporary account
RAND_HEX=$(openssl rand -hex 4 2>/dev/null || printf '%08x' "$((RANDOM * RANDOM))")
REHEARSAL_TIMESTAMP=$(date -u +"%Y%m%dT%H%M%SZ")
COMPACT_TS=$(date -u +"%Y%m%d%H%M%S")
REHEARSAL_DB="ordoreh${COMPACT_TS}${RAND_HEX}"
REHEARSAL_DB_USER="ordoreh${RAND_HEX}"
REHEARSAL_DB_PASS=$(openssl rand -hex 20 2>/dev/null || printf '%s%s' "$(date +%s%N)" "$$" | sha256sum | head -c 32)
if [ "$PROD_DB_HOST" = "127.0.0.1" ] || [ "$PROD_DB_HOST" = "localhost" ]; then
    REHEARSAL_HOST_GRANT="$PROD_DB_HOST"
else
    REHEARSAL_HOST_GRANT="%"
fi

if [[ ! "$REHEARSAL_DB" =~ ^[a-zA-Z0-9]+$ ]] || [ "$REHEARSAL_DB" = "$PROD_DB_NAME" ]; then
    echo "FATAL: Rehearsal schema '$REHEARSAL_DB' failed alphanumeric wildcard-free guard!" >&2
    exit 8
fi

echo "=== STEP 2: PROVISIONING WILDCARD-FREE DISPOSABLE SCHEMA & RESTRICTED ACCOUNT ==="
echo "Disposable Schema:  $REHEARSAL_DB"
echo "Restricted Account: ${REHEARSAL_DB_USER}@${REHEARSAL_HOST_GRANT}"

EXISTS_CHECK=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '${REHEARSAL_DB}';")
if [ "$EXISTS_CHECK" -ne 0 ]; then
    echo "ERROR: Rehearsal schema ${REHEARSAL_DB} already exists." >&2
    exit 9
fi

MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -e "
    CREATE DATABASE \`${REHEARSAL_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE USER '${REHEARSAL_DB_USER}'@'${REHEARSAL_HOST_GRANT}' IDENTIFIED BY '${REHEARSAL_DB_PASS}';
    GRANT ALL PRIVILEGES ON \`${REHEARSAL_DB}\`.* TO '${REHEARSAL_DB_USER}'@'${REHEARSAL_HOST_GRANT}';
    FLUSH PRIVILEGES;
"

# Verify production database access is strictly DENIED for rehearsal account
if MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" -e "USE \`${PROD_DB_NAME}\`;" >/dev/null 2>&1; then
    echo "FATAL: Rehearsal user '${REHEARSAL_DB_USER}' has access to production database '${PROD_DB_NAME}'!" >&2
    exit 22
fi
if MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" -e "SELECT 1 FROM \`${PROD_DB_NAME}\`.users LIMIT 1;" >/dev/null 2>&1; then
    echo "FATAL: Rehearsal user '${REHEARSAL_DB_USER}' can read production table '${PROD_DB_NAME}.users'!" >&2
    exit 23
fi
echo "ACCESS_RESTRICTIONS_CONFIRMED: Account '${REHEARSAL_DB_USER}@${REHEARSAL_HOST_GRANT}' has ZERO access to '${PROD_DB_NAME}'."

# Restore ORIGINAL UNMODIFIED archive strictly using the restricted rehearsal account
echo "Restoring unmodified backup archive into ${REHEARSAL_DB}..."
gunzip -c "$VERIFIED_BACKUP_PATH" | MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB"

RESTORED_EVENTS=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.events WHERE event_schema = '${REHEARSAL_DB}';")
if [ "$RESTORED_EVENTS" -ne 0 ]; then
    echo "ERROR: Restored rehearsal schema contains $RESTORED_EVENTS scheduled events (expected 0)." >&2
    exit 24
fi

BASE_COUNT=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "SELECT COUNT(*) FROM migrations;")
BASE_MAX_BATCH=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "SELECT COALESCE(MAX(batch),0) FROM migrations;")
echo "REHEARSAL_BASE_VERIFIED: Migrations=$BASE_COUNT MaxBatch=$BASE_MAX_BATCH"
if [ "$BASE_COUNT" -ne 509 ]; then
    echo "ERROR: Rehearsal baseline migration count is $BASE_COUNT (expected 509)." >&2
    exit 10
fi

# Canonical schema compatibility fingerprint (F04: tables, columns, types, nullability, defaults, indexes, PKs, uniques, FKs)
compute_canonical_schema_fingerprint() {
    local host="$1" port="$2" user="$3" pass="$4" schema="$5"
    MYSQL_PWD="$pass" mysql --host="$host" --port="$port" --user="$user" -N -e "
        SELECT CONCAT('T|', table_name, '|', COALESCE(engine,''), '|', COALESCE(table_collation,''))
        FROM information_schema.tables
        WHERE table_schema = '${schema}' AND table_type = 'BASE TABLE'
        ORDER BY table_name;
        SELECT CONCAT('C|', table_name, '|', ordinal_position, '|', column_name, '|', column_type, '|', is_nullable, '|', COALESCE(column_default,'<NULL>'), '|', COALESCE(extra,''))
        FROM information_schema.columns
        WHERE table_schema = '${schema}'
        ORDER BY table_name, ordinal_position;
        SELECT CONCAT('I|', table_name, '|', index_name, '|', non_unique, '|', seq_in_index, '|', column_name, '|', COALESCE(sub_part,''), '|', index_type)
        FROM information_schema.statistics
        WHERE table_schema = '${schema}'
        ORDER BY table_name, index_name, seq_in_index;
        SELECT CONCAT('F|', k.table_name, '|', k.constraint_name, '|', k.ordinal_position, '|', k.column_name, '|', COALESCE(k.referenced_table_name,''), '|', COALESCE(k.referenced_column_name,''), '|', COALESCE(r.update_rule,''), '|', COALESCE(r.delete_rule,''))
        FROM information_schema.key_column_usage k
        LEFT JOIN information_schema.referential_constraints r
            ON r.constraint_schema = k.table_schema
           AND r.constraint_name = k.constraint_name
           AND r.table_name = k.table_name
        WHERE k.table_schema = '${schema}'
          AND k.referenced_table_name IS NOT NULL
        ORDER BY k.table_name, k.constraint_name, k.ordinal_position;
    " | sha256sum | awk '{print $1}'
}

# Deterministic non-PII value-level SHA-256 fingerprint across critical existing records (F05)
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

# Capture pre-migration data, deterministic value, and table invariants inside rehearsal schema
DATA_FINGERPRINT_PRE=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "
    SELECT CONCAT(
        'users:', (SELECT COUNT(*) FROM users), ':', COALESCE((SELECT SUM(id) FROM users),0),
        '|deals:', (SELECT COUNT(*) FROM deals), ':', COALESCE((SELECT SUM(id) FROM deals),0),
        '|services:', (SELECT COUNT(*) FROM services), ':', COALESCE((SELECT SUM(id) FROM services),0),
        '|products:', (SELECT COUNT(*) FROM products), ':', COALESCE((SELECT SUM(id) FROM products),0),
        '|transmittals:', (SELECT COUNT(*) FROM transmittals), ':', COALESCE((SELECT SUM(id) FROM transmittals),0)
    );
")
VALUE_FINGERPRINT_PRE=$(compute_critical_value_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$REHEARSAL_DB_USER" "$REHEARSAL_DB_PASS" "$REHEARSAL_DB")
PRE_TABLE_COUNT=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${REHEARSAL_DB}' AND table_type='BASE TABLE';")
echo "REHEARSAL_PRE_FINGERPRINT: Tables=$PRE_TABLE_COUNT Data=$DATA_FINGERPRINT_PRE"
echo "REHEARSAL_PRE_VALUE_FINGERPRINT (ZERO_PII): $VALUE_FINGERPRINT_PRE"

# 10. Provision genuinely isolated Laravel runtime (storage, bootstrap caches, env, external integrations disabled)
REHEARSAL_RUNTIME_DIR=$(mktemp -d /tmp/ordo_rehearsal_rt_XXXXXXXXXX)
mkdir -p \
    "${REHEARSAL_RUNTIME_DIR}/storage/app/public" \
    "${REHEARSAL_RUNTIME_DIR}/storage/framework/cache/data" \
    "${REHEARSAL_RUNTIME_DIR}/storage/framework/sessions" \
    "${REHEARSAL_RUNTIME_DIR}/storage/framework/views" \
    "${REHEARSAL_RUNTIME_DIR}/storage/logs" \
    "${REHEARSAL_RUNTIME_DIR}/bootstrap_cache"
chmod -R 700 "$REHEARSAL_RUNTIME_DIR"

REHEARSAL_ENV_FILE="${CANDIDATE_DIR}/.env.isolated_rehearsal"
cat << EOF > "$REHEARSAL_ENV_FILE"
APP_NAME=ORDO_REHEARSAL
APP_ENV=isolated_rehearsal
APP_KEY=${SHARED_APP_KEY}
APP_DEBUG=false
APP_URL=http://127.0.0.1

DB_CONNECTION=mysql
DB_HOST=${PROD_DB_HOST}
DB_PORT=${PROD_DB_PORT}
DB_DATABASE=${REHEARSAL_DB}
DB_USERNAME=${REHEARSAL_DB_USER}
DB_PASSWORD=${REHEARSAL_DB_PASS}

APP_CONFIG_CACHE=${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/config.php
APP_ROUTES_CACHE=${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/routes-v7.php
APP_EVENTS_CACHE=${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/events.php
APP_PACKAGES_CACHE=${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/packages.php
APP_SERVICES_CACHE=${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/services.php

VIEW_COMPILED_PATH=${REHEARSAL_RUNTIME_DIR}/storage/framework/views
CACHE_STORE=array
CACHE_DRIVER=array
SESSION_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
BROADCAST_CONNECTION=null
FILESYSTEM_DISK=local
LOG_CHANNEL=single
LOG_PATH=${REHEARSAL_RUNTIME_DIR}/storage/logs/laravel.log
TELESCOPE_ENABLED=false
PULSE_ENABLED=false
HORIZON_ENABLED=false
ORDO_TRANSMITTAL_DISPATCH_ENABLED=false
ORDO_BREVO_OUTBOX_ENABLED=false
GMAIL_SYNC_ENABLED=false
MESSENGER_OUTBOUND_ENABLED=false
GOOGLE_CALENDAR_ENABLED=false
GOOGLE_MEET_ENABLED=false
WEBHOOK_DISPATCH_ENABLED=false
SCOUT_DRIVER=null
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
STRIPE_KEY=
STRIPE_SECRET=
BREVO_API_KEY=
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
MESSENGER_PAGE_ACCESS_TOKEN=
EOF
chmod 600 "$REHEARSAL_ENV_FILE"
cp "$REHEARSAL_ENV_FILE" "${CANDIDATE_DIR}/.env"
chmod 600 "${CANDIDATE_DIR}/.env"
CREATED_CAND_ENV="true"

# Reuse existing production vendor dependencies read-only if candidate has no vendor
if [ ! -f "${CANDIDATE_DIR}/vendor/autoload.php" ]; then
    ln -sfn "${ACTIVE_PHYSICAL}/vendor" "${CANDIDATE_DIR}/vendor"
fi

# Export isolated bootstrap cache paths so Laravel never reads/writes shared caches
export APP_ENV="isolated_rehearsal"
export APP_CONFIG_CACHE="${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/config.php"
export APP_ROUTES_CACHE="${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/routes-v7.php"
export APP_EVENTS_CACHE="${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/events.php"
export APP_PACKAGES_CACHE="${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/packages.php"
export APP_SERVICES_CACHE="${REHEARSAL_RUNTIME_DIR}/bootstrap_cache/services.php"
export DB_CONNECTION="mysql"
export DB_HOST="$PROD_DB_HOST"
export DB_PORT="$PROD_DB_PORT"
export DB_DATABASE="$REHEARSAL_DB"
export DB_USERNAME="$REHEARSAL_DB_USER"
export DB_PASSWORD="$REHEARSAL_DB_PASS"

cd "$CANDIDATE_DIR"

# 11. Verify actual Laravel SQL runtime identity (DATABASE(), CURRENT_USER(), VERSION())
SQL_VERIFICATION=$(REH_STORAGE="${REHEARSAL_RUNTIME_DIR}/storage" php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->useStoragePath(getenv("REH_STORAGE"));
    if (method_exists($app, "loadEnvironmentFrom")) {
        $app->loadEnvironmentFrom(".env.isolated_rehearsal");
    }
    $app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();
    use Illuminate\Support\Facades\DB;
    $row = DB::selectOne("SELECT DATABASE() as db, CURRENT_USER() as usr, VERSION() as ver");
    echo "DATABASE=" . ($row->db ?? "") . "|USER=" . ($row->usr ?? "") . "|VERSION=" . ($row->ver ?? "");
')
RESOLVED_DB=$(echo "$SQL_VERIFICATION" | cut -d'|' -f1 | cut -d'=' -f2)
RESOLVED_USER=$(echo "$SQL_VERIFICATION" | cut -d'|' -f2 | cut -d'=' -f2)
RESOLVED_VERSION=$(echo "$SQL_VERIFICATION" | cut -d'|' -f3 | cut -d'=' -f2)
echo "LARAVEL_RUNTIME_VERIFIED: Database=$RESOLVED_DB User=$RESOLVED_USER Version=$RESOLVED_VERSION"

if [ "$RESOLVED_DB" != "$REHEARSAL_DB" ] || [ "$RESOLVED_DB" = "$PROD_DB_NAME" ]; then
    echo "FATAL: Laravel connected to unexpected schema ($RESOLVED_DB != $REHEARSAL_DB)!" >&2
    exit 11
fi
if [[ "$RESOLVED_USER" != "${REHEARSAL_DB_USER}@"* ]]; then
    echo "FATAL: Laravel authenticated as unexpected DB user ($RESOLVED_USER)!" >&2
    exit 12
fi
if [[ ! "$RESOLVED_VERSION" =~ ^8\.4\. ]]; then
    echo "FATAL: MySQL version ($RESOLVED_VERSION) is not 8.4 LTS!" >&2
    exit 12
fi

# 12. Verify FULL pending migration set equals exactly 18 approved Deals + 1 deferred Messenger
ACTUAL_PENDING_JSON=$(REH_STORAGE="${REHEARSAL_RUNTIME_DIR}/storage" php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->useStoragePath(getenv("REH_STORAGE"));
    if (method_exists($app, "loadEnvironmentFrom")) {
        $app->loadEnvironmentFrom(".env.isolated_rehearsal");
    }
    $app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();
    use Illuminate\Support\Facades\DB;
    $ran = DB::table("migrations")->pluck("migration")->toArray();
    $files = array_map(fn($f) => basename($f, ".php"), glob("database/migrations/*.php"));
    $pending = array_values(array_diff($files, $ran));
    sort($pending);
    echo json_encode($pending);
')

EXPECTED_FULL_PENDING=$(printf '%s\n' "${APPROVED_NAMES[@]}" "$DEFERRED_MESSENGER_MIGRATION" | sort | php -r '
    $lines = array_values(array_filter(array_map("trim", file("php://stdin"))));
    echo json_encode($lines);
')

if [ "$ACTUAL_PENDING_JSON" != "$EXPECTED_FULL_PENDING" ]; then
    echo "ERROR: Full pending migration set does not match exact expected set (18 Deals + 1 deferred Messenger)!" >&2
    echo "Actual pending:   $ACTUAL_PENDING_JSON" >&2
    echo "Expected pending: $EXPECTED_FULL_PENDING" >&2
    exit 13
fi
echo "FULL_PENDING_SET_VERIFIED: Exactly 18 approved Deals + 1 deferred Messenger pending (0 unexpected)."

# 13. Execute ONLY the explicit validated 18-migration allowlist via --path=
echo "=== STEP 3: EXECUTING EXPLICIT 18-MIGRATION ALLOWLIST ON ISOLATED SCHEMA ==="
php artisan migrate --env=isolated_rehearsal --force "${MIGRATION_PATHS_ARGS[@]}"

# 14. Verify exact post-migration ledger, dynamic batch, deferred Messenger pending, and schema/data invariants
EXPECTED_FINAL_COUNT=$((BASE_COUNT + 18))
EXPECTED_NEW_BATCH=$((BASE_MAX_BATCH + 1))

POST_COUNT=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "SELECT COUNT(*) FROM migrations;")
POST_MAX_BATCH=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "SELECT COALESCE(MAX(batch),0) FROM migrations;")
NEW_BATCH_ROWS=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT migration FROM migrations WHERE batch = ${POST_MAX_BATCH} ORDER BY migration;")

echo "POST_REHEARSAL_LEDGER: Count=$POST_COUNT (Expected: $EXPECTED_FINAL_COUNT) | ActualBatch=$POST_MAX_BATCH (Expected: $EXPECTED_NEW_BATCH)"
if [ "$POST_COUNT" -ne "$EXPECTED_FINAL_COUNT" ] || [ "$POST_MAX_BATCH" -ne "$EXPECTED_NEW_BATCH" ]; then
    echo "ERROR: Post-rehearsal ledger mismatch (count=$POST_COUNT batch=$POST_MAX_BATCH)." >&2
    exit 15
fi

EXPECTED_BATCH_SORTED=$(printf '%s\n' "${APPROVED_NAMES[@]}" | sort)
if [ "$NEW_BATCH_ROWS" != "$EXPECTED_BATCH_SORTED" ]; then
    echo "ERROR: Newly executed batch entries do not match exact 18 approved Deals migrations!" >&2
    exit 16
fi

# Confirm deferred Messenger migration remained PENDING and its 3 tables STILL do not exist
DEF_IN_LEDGER=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT COUNT(*) FROM migrations WHERE migration = '${DEFERRED_MESSENGER_MIGRATION}';")
DEF_TABLES_EXIST=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${REHEARSAL_DB}' AND table_name IN ('messaging_webhook_events','messaging_provider_peers','messaging_provider_receipts');")
if [ "$DEF_IN_LEDGER" -ne 0 ] || [ "$DEF_TABLES_EXIST" -ne 0 ]; then
    echo "ERROR: Deferred Messenger migration was unexpectedly executed (ledger=$DEF_IN_LEDGER tables=$DEF_TABLES_EXIST)!" >&2
    exit 17
fi
echo "DEFERRED_MESSENGER_VERIFIED: ${DEFERRED_MESSENGER_MIGRATION} remains pending (0 Messenger tables created)."

# Verify expected Deals V2 schema objects exist and existing data fingerprints are 100% preserved
DEALS_NEW_TABLES=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${REHEARSAL_DB}' AND table_name IN ('proposals','deal_finance_documents','deal_payment_allocations');")
if [ "$DEALS_NEW_TABLES" -ne 3 ]; then
    echo "ERROR: Expected 3 new Deals V2 tables (proposals, deal_finance_documents, deal_payment_allocations), found $DEALS_NEW_TABLES." >&2
    exit 18
fi

POST_TABLE_COUNT=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${REHEARSAL_DB}' AND table_type='BASE TABLE';")
DATA_FINGERPRINT_POST=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "
    SELECT CONCAT(
        'users:', (SELECT COUNT(*) FROM users), ':', COALESCE((SELECT SUM(id) FROM users),0),
        '|deals:', (SELECT COUNT(*) FROM deals), ':', COALESCE((SELECT SUM(id) FROM deals),0),
        '|services:', (SELECT COUNT(*) FROM services), ':', COALESCE((SELECT SUM(id) FROM services),0),
        '|products:', (SELECT COUNT(*) FROM products), ':', COALESCE((SELECT SUM(id) FROM products),0),
        '|transmittals:', (SELECT COUNT(*) FROM transmittals), ':', COALESCE((SELECT SUM(id) FROM transmittals),0)
    );
")
VALUE_FINGERPRINT_POST=$(compute_critical_value_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$REHEARSAL_DB_USER" "$REHEARSAL_DB_PASS" "$REHEARSAL_DB")
MIGRATED_SCHEMA_FINGERPRINT=$(compute_canonical_schema_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$REHEARSAL_DB_USER" "$REHEARSAL_DB_PASS" "$REHEARSAL_DB")

# Distinguish authorized additive tables & expected backfills from preserved core legacy record values (F05)
AUTHORIZED_ADDITIVE_SUMMARY=$(MYSQL_PWD="$REHEARSAL_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$REHEARSAL_DB_USER" "$REHEARSAL_DB" -N -e "
    SELECT CONCAT(
        'proposals_rows=', (SELECT COUNT(*) FROM proposals),
        '|deal_finance_docs_rows=', (SELECT COUNT(*) FROM deal_finance_documents),
        '|deal_payment_allocs_rows=', (SELECT COUNT(*) FROM deal_payment_allocations),
        '|deals_with_stage=', (SELECT COUNT(*) FROM deals WHERE stage IS NOT NULL AND stage <> '')
    );
")

echo "SCHEMA_DIFF: Tables ${PRE_TABLE_COUNT} -> ${POST_TABLE_COUNT} (+$((POST_TABLE_COUNT - PRE_TABLE_COUNT)) additive tables) | CanonicalSchemaFP=${MIGRATED_SCHEMA_FINGERPRINT}"
echo "DATA_INVARIANT: Post=$DATA_FINGERPRINT_POST"
echo "VALUE_INVARIANT (ZERO_PII): Post=$VALUE_FINGERPRINT_POST"
echo "AUTHORIZED_ADDITIVE_SUMMARY: $AUTHORIZED_ADDITIVE_SUMMARY"
if [ "$POST_TABLE_COUNT" -lt "$PRE_TABLE_COUNT" ]; then
    echo "ERROR: Destructive table drop detected during rehearsal ($POST_TABLE_COUNT < $PRE_TABLE_COUNT)!" >&2
    exit 19
fi
if [ "$DATA_FINGERPRINT_POST" != "$DATA_FINGERPRINT_PRE" ] || [ "$VALUE_FINGERPRINT_POST" != "$VALUE_FINGERPRINT_PRE" ]; then
    echo "ERROR: Existing critical record count or deterministic value fingerprint changed during migration!" >&2
    exit 20
fi
echo "DATA_PRESERVATION_VERIFIED: 100% count, ID-sum, and deterministic critical value-level parity preserved."

# 14B. Isolated Candidate Deals V2 & Preserved Modules Functional Verification (Zero External Side Effects, Zero PII)
echo "=== STEP 3B: CANDIDATE FUNCTIONAL SMOKE VERIFICATION ON MIGRATED REHEARSAL DB ==="
CAND_FUNC_CHECK=$(
    cd "$CANDIDATE_DIR" && \
    REH_STORAGE="${REHEARSAL_RUNTIME_DIR}/storage" EXP_DB="$REHEARSAL_DB" EXP_USR="$REHEARSAL_DB_USER" \
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->useStoragePath(getenv("REH_STORAGE"));
        if (method_exists($app, "loadEnvironmentFrom")) {
            $app->loadEnvironmentFrom(".env.isolated_rehearsal");
        }
        $kernel = $app->make("Illuminate\Contracts\Http\Kernel");
        $kernel->bootstrap();
        use Illuminate\Http\Request;
        use Illuminate\Support\Facades\Auth;
        use Illuminate\Support\Facades\DB;

        $conn = DB::selectOne("SELECT DATABASE() as db, CURRENT_USER() as usr");
        if (($conn->db ?? "") !== getenv("EXP_DB") || !str_starts_with((string)($conn->usr ?? ""), getenv("EXP_USR") . "@")) {
            fwrite(STDERR, "ISOLATION_BREACH\n");
            exit(1);
        }
        $user = \App\Models\User::query()->whereIn(DB::raw("LOWER(role)"), ["superadmin", "admin"])->orderBy("id")->first();
        if (!$user) { fwrite(STDERR, "NO_ADMIN_USER\n"); exit(1); }

        $routes = ["/deals" => "deals", "/deals/create" => "deals_create", "/services" => "services", "/products" => "products"];
        $out = ["DB=" . $conn->db, "ROLE=" . strtolower((string)$user->role)];
        foreach ($routes as $uri => $label) {
            $req = Request::create($uri, "GET");
            $app->instance("request", $req);
            Auth::guard("web")->setUser($user);
            $res = $kernel->handle($req);
            $out[] = $label . "=" . $res->getStatusCode();
            $kernel->terminate($req, $res);
        }
        echo implode("|", $out);
    ' 2>&1
)
CAND_FUNC_EXIT=$?
echo "CANDIDATE_FUNCTIONAL_RESULT: $CAND_FUNC_CHECK"
if [ "$CAND_FUNC_EXIT" -ne 0 ] || [[ "$CAND_FUNC_CHECK" != *"|deals=200|deals_create=200|services=200|products=200" ]]; then
    echo "ERROR: Isolated candidate Deals V2 / preserved module functional check failed!" >&2
    exit 25
fi
echo "CANDIDATE_FUNCTIONAL_VERIFIED: Deals V2 (/deals, /deals/create) & preserved (/services, /products) returned HTTP 200 on migrated rehearsal DB."

# 15. Empirical backward compatibility test using an ISOLATED COPY of previous release ${EXPECTED_BASELINE_RELEASE} (F03)
echo "=== STEP 4: TESTING ISOLATED COPY OF PREVIOUS PRODUCTION APP (${EXPECTED_BASELINE_RELEASE}) AGAINST MIGRATED REHEARSAL DB ==="
PREV_RT_CACHE="${REHEARSAL_RUNTIME_DIR}/prev_bootstrap_cache"
PREV_ISOLATED_COPY="${REHEARSAL_RUNTIME_DIR}/prev_release_copy"
mkdir -p "$PREV_RT_CACHE"
chmod 700 "$PREV_RT_CACHE"

# Clone an isolated disposable copy of release ${EXPECTED_BASELINE_RELEASE} (NEVER boot directly from active production directory)
git clone --local --no-hardlinks --quiet "$ACTIVE_PHYSICAL" "$PREV_ISOLATED_COPY"
PREV_COPY_SHA=$(git -C "$PREV_ISOLATED_COPY" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
if [ "$PREV_COPY_SHA" != "$EXPECTED_BASELINE_SHA" ]; then
    echo "ERROR: Isolated previous-release copy SHA [$PREV_COPY_SHA] != expected [$EXPECTED_BASELINE_SHA]!" >&2
    exit 25
fi
rm -rf "${PREV_ISOLATED_COPY}/storage" "${PREV_ISOLATED_COPY}/.env"
ln -sfn "${ACTIVE_PHYSICAL}/vendor" "${PREV_ISOLATED_COPY}/vendor"
ln -sfn "${REHEARSAL_RUNTIME_DIR}/storage" "${PREV_ISOLATED_COPY}/storage"
cp "$REHEARSAL_ENV_FILE" "${PREV_ISOLATED_COPY}/.env"
chmod 600 "${PREV_ISOLATED_COPY}/.env"

COMPAT_CHECK=$(
    cd "$PREV_ISOLATED_COPY" && \
    APP_ENV="isolated_rehearsal" \
    APP_CONFIG_CACHE="${PREV_RT_CACHE}/config.php" \
    APP_ROUTES_CACHE="${PREV_RT_CACHE}/routes-v7.php" \
    APP_EVENTS_CACHE="${PREV_RT_CACHE}/events.php" \
    APP_PACKAGES_CACHE="${PREV_RT_CACHE}/packages.php" \
    APP_SERVICES_CACHE="${PREV_RT_CACHE}/services.php" \
    CACHE_STORE="array" CACHE_DRIVER="array" SESSION_DRIVER="array" QUEUE_CONNECTION="sync" MAIL_MAILER="array" \
    BROADCAST_CONNECTION="null" ORDO_TRANSMITTAL_DISPATCH_ENABLED="false" ORDO_BREVO_OUTBOX_ENABLED="false" \
    MESSENGER_OUTBOUND_ENABLED="false" GMAIL_SYNC_ENABLED="false" GOOGLE_CALENDAR_ENABLED="false" \
    GOOGLE_MEET_ENABLED="false" WEBHOOK_DISPATCH_ENABLED="false" \
    DB_CONNECTION="mysql" DB_HOST="$PROD_DB_HOST" DB_PORT="$PROD_DB_PORT" \
    DB_DATABASE="$REHEARSAL_DB" DB_USERNAME="$REHEARSAL_DB_USER" DB_PASSWORD="$REHEARSAL_DB_PASS" \
    REH_STORAGE="${REHEARSAL_RUNTIME_DIR}/storage" EXP_BASE="$PREV_ISOLATED_COPY" PROD_BASE="$ACTIVE_PHYSICAL" \
    EXP_DB="$REHEARSAL_DB" EXP_USR="$REHEARSAL_DB_USER" \
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->useStoragePath(getenv("REH_STORAGE"));
        $kernel = $app->make("Illuminate\Contracts\Http\Kernel");
        $kernel->bootstrap();
        use Illuminate\Http\Request;
        use Illuminate\Support\Facades\Auth;
        use Illuminate\Support\Facades\DB;

        $realBase = realpath(base_path());
        $expBase  = realpath(getenv("EXP_BASE"));
        $prodBase = realpath(getenv("PROD_BASE"));
        $realStor = realpath(storage_path());
        $expStor  = realpath(getenv("REH_STORAGE"));
        if ($realBase !== $expBase || $realBase === $prodBase || $realStor !== $expStor) {
            fwrite(STDERR, "PATH_ISOLATION_BREACH: base={$realBase} storage={$realStor}\n");
            exit(1);
        }

        $mailDrv  = (string) config("mail.default");
        $cacheDrv = (string) config("cache.default");
        $sessDrv  = (string) config("session.driver");
        $queueDrv = (string) config("queue.default");
        if ($mailDrv !== "array" || $cacheDrv !== "array" || $sessDrv !== "array" || $queueDrv !== "sync") {
            fwrite(STDERR, "DRIVER_ISOLATION_BREACH: mail={$mailDrv} cache={$cacheDrv} session={$sessDrv} queue={$queueDrv}\n");
            exit(1);
        }

        $conn = DB::selectOne("SELECT DATABASE() as db, CURRENT_USER() as usr");
        if (($conn->db ?? "") !== getenv("EXP_DB") || !str_starts_with((string)($conn->usr ?? ""), getenv("EXP_USR") . "@")) {
            fwrite(STDERR, "DB_ISOLATION_BREACH: db=" . ($conn->db ?? "") . " usr=" . ($conn->usr ?? "") . "\n");
            exit(1);
        }

        $d = \App\Models\Deal::query()->count();
        $u = \App\Models\User::query()->count();
        $s = DB::table("services")->count();
        $p = DB::table("products")->count();
        $t = DB::table("transmittals")->count();

        $user = \App\Models\User::query()->orderBy("id")->first();
        if (!$user) { fwrite(STDERR, "NO_USER\n"); exit(1); }

        $reqLogin = Request::create("/login", "GET");
        $app->instance("request", $reqLogin);
        $resLogin = $kernel->handle($reqLogin);
        $loginCode = $resLogin->getStatusCode();
        $kernel->terminate($reqLogin, $resLogin);

        $reqDeals = Request::create("/deals", "GET");
        $app->instance("request", $reqDeals);
        Auth::guard("web")->setUser($user);
        $resDeals = $kernel->handle($reqDeals);
        $dealsCode = $resDeals->getStatusCode();
        $kernel->terminate($reqDeals, $resDeals);

        echo "DB={$conn->db}|ISOLATED_COPY=YES|mail={$mailDrv}|cache={$cacheDrv}|session={$sessDrv}|queue={$queueDrv}|deals={$d}|users={$u}|services={$s}|products={$p}|transmittals={$t}|login_http={$loginCode}|deals_http={$dealsCode}";
    ' 2>&1
)
COMPAT_EXIT=$?
echo "BACKWARD_COMPAT_RESULT: $COMPAT_CHECK"
if [ "$COMPAT_EXIT" -ne 0 ] || [[ "$COMPAT_CHECK" != DB=${REHEARSAL_DB}\|ISOLATED_COPY=YES\|* ]] || [[ "$COMPAT_CHECK" != *"|login_http=200|deals_http=200" ]]; then
    echo "ERROR: Isolated copy of previous release ${EXPECTED_BASELINE_RELEASE} failed empirical compatibility test!" >&2
    exit 25
fi
echo "BACKWARD_COMPATIBILITY_VERIFIED: Isolated copy of release ${EXPECTED_BASELINE_RELEASE} ran cleanly against migrated schema ($COMPAT_CHECK)."

# 16. Verify live production database remained 100% untouched
PROD_POST_LEDGER_SHA=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT CONCAT(id,':',migration,':',batch) FROM \`${PROD_DB_NAME}\`.migrations ORDER BY id;" | sha256sum | awk '{print $1}')
PROD_POST_MIG_COUNT=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.migrations;")
if [ "$PROD_POST_MIG_COUNT" -ne "$PROD_PRE_MIG_COUNT" ] || [ "$PROD_POST_LEDGER_SHA" != "$PROD_PRE_LEDGER_SHA" ]; then
    echo "FATAL: Live production database ledger changed during rehearsal!" >&2
    exit 26
fi
echo "PRODUCTION_INTEGRITY_VERIFIED: Live DB '${PROD_DB_NAME}' ledger SHA unchanged ($PROD_POST_LEDGER_SHA)."

# 17. Record non-hardcoded empirical rehearsal & compatibility evidence
cat << EOF > "$REHEARSAL_EVIDENCE_FILE"
REHEARSAL_STATUS="PASS"
CANDIDATE_SHA="${ACTUAL_CANDIDATE_SHA}"
CANDIDATE_TREE="${ACTUAL_CANDIDATE_TREE}"
BASELINE_RELEASE_ID="${EXPECTED_BASELINE_RELEASE}"
BASELINE_SHA="${ACTIVE_BASELINE_SHA}"
REHEARSAL_TIMESTAMP="${REHEARSAL_TIMESTAMP}"
BASELINE_MIGRATIONS="${BASE_COUNT}"
APPLIED_ALLOWLIST_COUNT="18"
FINAL_MIGRATIONS="${POST_COUNT}"
FINAL_BATCH="${POST_MAX_BATCH}"
DEFERRED_MESSENGER_PENDING="true"
VERIFIED_BACKUP_PATH="${VERIFIED_BACKUP_PATH}"
VERIFIED_BACKUP_SHA="${CURRENT_BACKUP_SHA}"
DATA_FINGERPRINT_PRE="${DATA_FINGERPRINT_PRE}"
DATA_FINGERPRINT_POST="${DATA_FINGERPRINT_POST}"
VALUE_FINGERPRINT_PRE="${VALUE_FINGERPRINT_PRE}"
VALUE_FINGERPRINT_POST="${VALUE_FINGERPRINT_POST}"
AUTHORIZED_ADDITIVE_SUMMARY="${AUTHORIZED_ADDITIVE_SUMMARY}"
MIGRATED_SCHEMA_FINGERPRINT="${MIGRATED_SCHEMA_FINGERPRINT}"
PRODUCTION_LEDGER_SHA_BEFORE="${PROD_PRE_LEDGER_SHA}"
PRODUCTION_LEDGER_SHA_AFTER="${PROD_POST_LEDGER_SHA}"
EOF
chmod 600 "$REHEARSAL_EVIDENCE_FILE"

cat << EOF > "$COMPATIBILITY_EVIDENCE_FILE"
COMPATIBILITY_STATUS="PASS"
CANDIDATE_SHA="${ACTUAL_CANDIDATE_SHA}"
CANDIDATE_TREE="${ACTUAL_CANDIDATE_TREE}"
PREVIOUS_RELEASE_ID="${EXPECTED_BASELINE_RELEASE}"
PREVIOUS_RELEASE_SHA="${ACTIVE_BASELINE_SHA}"
COMPATIBILITY_TIMESTAMP="${REHEARSAL_TIMESTAMP}"
MIGRATED_SCHEMA_FINGERPRINT="${MIGRATED_SCHEMA_FINGERPRINT}"
EMPIRICAL_CHECK_RESULT="${COMPAT_CHECK}"
PRE_TABLE_COUNT="${PRE_TABLE_COUNT}"
POST_TABLE_COUNT="${POST_TABLE_COUNT}"
DATA_FINGERPRINT_MATCH="true"
EOF
chmod 600 "$COMPATIBILITY_EVIDENCE_FILE"

ln -sfn "$REHEARSAL_EVIDENCE_FILE" "$LATEST_REHEARSAL_LINK"

echo "REHEARSAL_EVIDENCE_SAVED: $REHEARSAL_EVIDENCE_FILE"
echo "COMPATIBILITY_CERTIFIED:  $COMPATIBILITY_EVIDENCE_FILE"
echo "======================================================================"
echo "MYSQL 8.4 ISOLATED MIGRATION REHEARSAL PASSED (100% EMPIRICALLY VERIFIED)"
echo "Candidate SHA:         $ACTUAL_CANDIDATE_SHA"
echo "Final Ledger:          $POST_COUNT entries (Actual Batch $POST_MAX_BATCH)"
echo "Deferred Messenger:    PENDING (verified absent from ledger & tables)"
echo "Schema Fingerprint:    $MIGRATED_SCHEMA_FINGERPRINT"
echo "Backward Compat:       VERIFIED on release $EXPECTED_BASELINE_RELEASE"
echo "======================================================================"
exit 0
