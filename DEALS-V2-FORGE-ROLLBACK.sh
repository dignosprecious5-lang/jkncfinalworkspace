#!/usr/bin/env bash
# ==============================================================================
# ORDO JK&C — DEALS V2.0.0 PRODUCTION APPLICATION ROLLBACK PROCEDURE
# (STEP 15.34.6 FINAL WRITER ISOLATION & RELEASE 84459447 ALIGNMENT)
# Target Site: ordo.jknc.io
# Server: jkandc (Ubuntu 24.04 LTS)
# Site Directory: /home/forge/ordo.jknc.io
# Rollback Target Release: /home/forge/ordo.jknc.io/releases/84459447
# Rollback Target SHA: 9bac901ee6c5abe6891c930dcf1efcd110c8472f
# Authorized Service Commands:
#   /usr/sbin/service php8.5-fpm reload
#   /usr/bin/supervisorctl status | stop <prog> | start <prog>
# Scope: Application-only atomic symlink reversion with ZERO DATA LOSS.
#        NEVER performs an automatic destructive database rollback.
# ==============================================================================
set -euo pipefail
umask 077

SITE_DIR="${SITE_DIR:-/home/forge/ordo.jknc.io}"
SHARED_ENV="${SHARED_ENV:-${SITE_DIR}/.env}"
SHARED_STORAGE="${SITE_DIR}/storage"
TARGET_PREV_RELEASE="${TARGET_PREV_RELEASE:-84459447}"
TARGET_PREV_SHA="${TARGET_PREV_SHA:-9bac901ee6c5abe6891c930dcf1efcd110c8472f}"
PREV_RELEASE_DIR="${SITE_DIR}/releases/${TARGET_PREV_RELEASE}"
EXPECTED_CANDIDATE_SHA="d4b56f5affae47b587c513703208e9645bde9e44"
EXPECTED_CANDIDATE_TREE="6c85fd7bceffbc5233442825ae8775892e69bea4"
EXPECTED_SOURCE_DB="${EXPECTED_SOURCE_DB:-jknc}"
BACKUP_DIR="${BACKUP_DIR:-/home/forge/ordo-db-backups}"
LOCK_DIR="${LOCK_DIR:-/home/forge/.ordo_locks}"
LOCK_FILE="${LOCK_DIR}/ordo_production_deploy.lock"
MAINT_SECRET_FILE="${LOCK_DIR}/last_rollback_bypass.secret"

ROLLBACK_STEP="INIT"
LOCK_ACQUIRED="false"
PREEXISTING_MAINTENANCE="false"
MAINTENANCE_ENTERED_BY_US="false"
WORKERS_STOPPED_BY_US="false"
WORKERS_RESTORED_BY_US="false"
CRONTAB_SUSPENDED_BY_US="false"
CRON_OP_ID="rollback_$(date -u +%Y%m%dT%H%M%SZ)_$$"
CRONTAB_BACKUP_FILE="${LOCK_DIR}/ordo_crontab_backup_${CRON_OP_ID}.cron"
CRONTAB_SUSPENDED_FILE="${LOCK_DIR}/ordo_crontab_suspended_${CRON_OP_ID}.cron"
CRONTAB_BACKUP_LATEST="${LOCK_DIR}/ordo_crontab_latest_backup.cron"
CRONTAB_SHA_LATEST="${LOCK_DIR}/ordo_crontab_latest_backup.sha256"
ORIG_CRONTAB_SHA=""
SUSPENDED_CRONTAB_SHA=""
SYMLINK_REVERTED="false"
PREV_RUNNING_WORKERS=()
EMERGENCY_SECRET_FILE="${LOCK_DIR}/emergency_rollback_containment.secret"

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

restore_previously_running_workers() {
    local mode="${1:-best_effort}"
    local restore_failed=0
    if [ "$WORKERS_STOPPED_BY_US" = "true" ] && [ "${#PREV_RUNNING_WORKERS[@]}" -gt 0 ]; then
        echo "Restoring ONLY previously RUNNING Supervisor workers: ${PREV_RUNNING_WORKERS[*]}"
        local prog
        for prog in "${PREV_RUNNING_WORKERS[@]}"; do
            if ! sudo -n /usr/bin/supervisorctl start "$prog"; then
                echo "ERROR: Failed to restart Supervisor worker '$prog'" >&2
                restore_failed=1
            else
                WORKERS_RESTORED_BY_US="true"
            fi
        done
        if [ "$restore_failed" -eq 0 ]; then
            WORKERS_STOPPED_BY_US="false"
        elif [ "$mode" = "strict" ]; then
            echo "ROLLBACK_FAILURE: One or more previously running Supervisor workers failed to restart!" >&2
            return 76
        fi
    fi
    return 0
}

# Reversible suspension & exact restoration of ONLY identified ORDO cron queue:work entries (F08/F09)
suspend_ordo_cron_workers() {
    if ! command -v crontab >/dev/null 2>&1; then
        echo "ROLLBACK_ABORT: Mandatory utility 'crontab' is missing; cannot suspend cron queue workers." >&2
        return 64
    fi
    local raw_rc=0
    local cron_err_file="${LOCK_DIR}/crontab_inspect_err_$$.tmp"
    crontab -l > "$CRONTAB_BACKUP_FILE" 2>"$cron_err_file" || raw_rc=$?
    if [ "$raw_rc" -ne 0 ]; then
        if grep -qi 'no crontab for' "$cron_err_file" 2>/dev/null; then
            : > "$CRONTAB_BACKUP_FILE"
        else
            local err_summary
            err_summary=$(head -n 2 "$cron_err_file" 2>/dev/null | tr '\n' ' ')
            rm -f "$cron_err_file"
            echo "ROLLBACK_ABORT: F08 fail-closed — 'crontab -l' failed unexpectedly (rc=${raw_rc}: ${err_summary:-UNKNOWN}); refusing to treat as empty crontab!" >&2
            return 64
        fi
    fi
    rm -f "$cron_err_file"
    chmod 600 "$CRONTAB_BACKUP_FILE"
    ORIG_CRONTAB_SHA=$(sha256sum "$CRONTAB_BACKUP_FILE" | awk '{print $1}')

    local parse_out
    parse_out=$(SRC_CRON="$CRONTAB_BACKUP_FILE" DST_CRON="$CRONTAB_SUSPENDED_FILE" SITE_DIR_PATH="$SITE_DIR" OP_ID="$CRON_OP_ID" OWNER_NAME="$(whoami)" php -r '
        $src = file_get_contents(getenv("SRC_CRON"));
        if ($src === false) { fwrite(STDERR, "READ_FAIL\n"); exit(2); }
        $site = getenv("SITE_DIR_PATH");
        $opId = getenv("OP_ID");
        $owner = getenv("OWNER_NAME");
        $lines = $src === "" ? [] : preg_split("/\r\n|\n|\r/", $src);
        $hasTrailingNl = ($src !== "" && str_ends_with($src, "\n"));
        if ($hasTrailingNl && count($lines) > 0 && $lines[count($lines) - 1] === "") {
            array_pop($lines);
        }
        $outLines = [];
        $matched = [];
        $preSusp = 0;
        foreach ($lines as $idx => $line) {
            $trim = ltrim($line);
            if (str_starts_with($trim, "# [ORDO_MAINT_SUSPENDED:")) {
                $preSusp++;
                $outLines[] = $line;
                continue;
            }
            if ($trim !== "" && !str_starts_with($trim, "#")
                && (str_contains($line, $site) || str_contains($line, "ordo.jknc.io"))
                && preg_match("/\bartisan\s+queue:(?:work|listen)\b/", $line)) {
                $parts = preg_split("/\s+/", trim($line), 6);
                $sched = implode(" ", array_slice($parts, 0, 5));
                $cmd = $parts[5] ?? "";
                preg_match_all("/--[a-zA-Z0-9_-]+(?:=[^\s'\''\"]+)?/", $cmd, $mOpts);
                $opts = implode(" ", $mOpts[0] ?? []);
                $matched[] = "line=" . ($idx + 1) . ";owner=" . $owner . ";schedule=" . $sched . ";path=" . $site . ";options=" . ($opts !== "" ? $opts : "DEFAULT");
                $outLines[] = "# [ORDO_MAINT_SUSPENDED:" . $opId . "] " . $line;
            } else {
                $outLines[] = $line;
            }
        }
        $newContent = count($outLines) > 0 ? implode("\n", $outLines) . "\n" : "";
        if (file_put_contents(getenv("DST_CRON"), $newContent) === false) { fwrite(STDERR, "WRITE_FAIL\n"); exit(3); }
        echo "MATCHES=" . count($matched) . "|PRESUSP=" . $preSusp . "|DETAILS=" . (count($matched) > 0 ? implode(" || ", $matched) : "NONE");
    ') || return 64
    chmod 600 "$CRONTAB_SUSPENDED_FILE"

    local match_count presusp_count
    match_count=$(echo "$parse_out" | awk -F'|' '{print $1}' | cut -d'=' -f2)
    presusp_count=$(echo "$parse_out" | awk -F'|' '{print $2}' | cut -d'=' -f2)
    echo "CRON_QUEUE_WORKER_INSPECTION: ${parse_out} | orig_sha=${ORIG_CRONTAB_SHA}"

    if [ "${match_count:-0}" -gt 0 ]; then
        cp "$CRONTAB_BACKUP_FILE" "$CRONTAB_BACKUP_LATEST"
        chmod 600 "$CRONTAB_BACKUP_LATEST"
        printf '%s  %s\n' "$ORIG_CRONTAB_SHA" "$CRONTAB_BACKUP_FILE" > "$CRONTAB_SHA_LATEST"
        chmod 600 "$CRONTAB_SHA_LATEST"

        if ! crontab "$CRONTAB_SUSPENDED_FILE"; then
            echo "ROLLBACK_ABORT: Failed to install suspended crontab!" >&2
            return 64
        fi
        CRONTAB_SUSPENDED_BY_US="true"

        local active_remaining
        active_remaining=$( { crontab -l 2>/dev/null || true; } | { grep -Ev '^\s*#' || true; } | { grep -cE "(${SITE_DIR}|ordo\.jknc\.io).*artisan[[:space:]]+queue:(work|listen)" || true; } )
        if [ "${active_remaining:-0}" -ne 0 ]; then
            echo "ROLLBACK_ABORT: Active ORDO cron queue:work entry still present after suspension!" >&2
            return 64
        fi
        SUSPENDED_CRONTAB_SHA=$(crontab -l 2>/dev/null | sha256sum | awk '{print $1}')
        echo "CRON_WORKER_SUSPENDED: Suspended ${match_count} ORDO queue:work cron entry(ies) (orig_sha=${ORIG_CRONTAB_SHA}, susp_sha=${SUSPENDED_CRONTAB_SHA})."
    elif [ "${presusp_count:-0}" -gt 0 ] && [ -f "$CRONTAB_BACKUP_LATEST" ] && [ -f "$CRONTAB_SHA_LATEST" ]; then
        local latest_exp_sha latest_act_sha
        latest_exp_sha=$(awk '{print $1}' "$CRONTAB_SHA_LATEST")
        latest_act_sha=$(sha256sum "$CRONTAB_BACKUP_LATEST" | awk '{print $1}')
        if [ "$latest_exp_sha" = "$latest_act_sha" ]; then
            SUSPENDED_CRONTAB_SHA="$ORIG_CRONTAB_SHA"
            cp "$CRONTAB_BACKUP_LATEST" "$CRONTAB_BACKUP_FILE"
            chmod 600 "$CRONTAB_BACKUP_FILE"
            ORIG_CRONTAB_SHA="$latest_exp_sha"
            CRONTAB_SUSPENDED_BY_US="true"
            echo "CRON_WORKER_ADOPTED_PRIOR_SUSPENSION: Will restore verified pre-deploy original crontab (SHA-256: $ORIG_CRONTAB_SHA) after rollback succeeds."
        else
            echo "CRON_WORKER_AUDIT: Prior suspended marker found; latest backup SHA mismatch — operator must verify crontab manually." >&2
        fi
    else
        rm -f "$CRONTAB_SUSPENDED_FILE"
        echo "CRON_WORKER_AUDIT: Zero active ORDO queue:work cron entries required suspension (orig_sha=${ORIG_CRONTAB_SHA})."
    fi
    return 0
}

restore_suspended_crontab() {
    local mode="${1:-best_effort}"
    if [ "$CRONTAB_SUSPENDED_BY_US" = "true" ] && [ -f "$CRONTAB_BACKUP_FILE" ]; then
        # F09: Concurrent crontab change protection — refuse to clobber out-of-band crontab edits
        if [ -n "${SUSPENDED_CRONTAB_SHA:-}" ]; then
            local current_cron_sha
            current_cron_sha=$(crontab -l 2>/dev/null | sha256sum | awk '{print $1}')
            if [ "$current_cron_sha" != "$SUSPENDED_CRONTAB_SHA" ]; then
                echo "ERROR: F09 concurrent crontab modification detected (current=${current_cron_sha} != suspended=${SUSPENDED_CRONTAB_SHA})! Refusing to overwrite concurrent edits; original backup preserved at $CRONTAB_BACKUP_FILE." >&2
                [ "$mode" = "strict" ] && return 77
                return 0
            fi
        fi
        echo "Restoring exact preserved original crontab from $CRONTAB_BACKUP_FILE (expected SHA: $ORIG_CRONTAB_SHA)..."
        if ! crontab "$CRONTAB_BACKUP_FILE"; then
            echo "ERROR: Failed to reinstall original crontab from $CRONTAB_BACKUP_FILE!" >&2
            [ "$mode" = "strict" ] && return 77
            return 0
        fi
        local restored_sha
        restored_sha=$(crontab -l 2>/dev/null | sha256sum | awk '{print $1}')
        if [ "$restored_sha" != "$ORIG_CRONTAB_SHA" ]; then
            echo "ERROR: Restored crontab SHA-256 mismatch (restored=${restored_sha} != original=${ORIG_CRONTAB_SHA})!" >&2
            [ "$mode" = "strict" ] && return 77
            return 0
        fi
        CRONTAB_SUSPENDED_BY_US="false"
        echo "CRONTAB_RESTORED_VERIFIED: Exact original crontab restored (SHA-256: $restored_sha)."
    fi
    return 0
}

# Active post-activation / post-reversion failure containment (F01 + Step 15.34.6 cron containment)
enforce_emergency_containment() {
    local active_dir="${SITE_DIR}/current"
    local maint_state="UNKNOWN"
    if [ -f "${SHARED_STORAGE}/framework/down" ]; then
        maint_state="ALREADY_DOWN"
    elif [ -d "$active_dir" ]; then
        local emerg_secret
        emerg_secret=$(openssl rand -hex 24 2>/dev/null || printf '%s%s' "$(date +%s%N)" "$$" | sha256sum | head -c 48)
        printf '%s\n' "$emerg_secret" > "$EMERGENCY_SECRET_FILE" 2>/dev/null || true
        chmod 600 "$EMERGENCY_SECRET_FILE" 2>/dev/null || true
        if (cd "$active_dir" && php artisan down --render="errors::503" --secret="$emerg_secret" >/dev/null 2>&1); then
            maint_state="ENFORCED_DOWN"
        else
            maint_state="FAILED_TO_ENTER_DOWN"
        fi
        unset emerg_secret
    fi
    local stopped_owned=""
    if [ "${#PREV_RUNNING_WORKERS[@]}" -gt 0 ] && { [ "$WORKERS_RESTORED_BY_US" = "true" ] || [ "$WORKERS_STOPPED_BY_US" = "false" ]; }; then
        local prog
        for prog in "${PREV_RUNNING_WORKERS[@]}"; do
            if sudo -n /usr/bin/supervisorctl stop "$prog" >/dev/null 2>&1; then
                stopped_owned="${stopped_owned} ${prog}"
            fi
        done
        WORKERS_STOPPED_BY_US="true"
        WORKERS_RESTORED_BY_US="false"
    fi
    local cron_state="UNCHANGED"
    if [ "${CRONTAB_SUSPENDED_BY_US:-false}" = "true" ]; then
        cron_state="KEPT_SUSPENDED"
    elif [ -n "${CRONTAB_SUSPENDED_FILE:-}" ] && [ -f "$CRONTAB_SUSPENDED_FILE" ]; then
        if crontab "$CRONTAB_SUSPENDED_FILE" >/dev/null 2>&1; then
            CRONTAB_SUSPENDED_BY_US="true"
            cron_state="RESUSPENDED"
        else
            cron_state="FAILED_TO_RESUSPEND"
        fi
    fi
    echo "CONTAINMENT_ENFORCED: maintenance=${maint_state} down_file=$([ -f "${SHARED_STORAGE}/framework/down" ] && echo PRESENT || echo MISSING) stopped_owned_workers=${stopped_owned:-NONE} cron_queue_worker=${cron_state} orig_crontab_backup=${CRONTAB_BACKUP_FILE:-NONE} orig_crontab_sha=${ORIG_CRONTAB_SHA:-NONE}" >&2
}

cleanup() {
    local EXIT_CODE=$?
    if [ "$EXIT_CODE" -ne 0 ]; then
        echo "ROLLBACK_HALTED: Failed at step [$ROLLBACK_STEP] (exit code $EXIT_CODE)." >&2
        if [ "$SYMLINK_REVERTED" = "true" ] || [ "$MAINTENANCE_ENTERED_BY_US" = "true" ]; then
            echo "EMERGENCY_CONTAINMENT: Actively restoring maintenance mode and stopping owned rollback workers..." >&2
            enforce_emergency_containment
        elif [ "$PREEXISTING_MAINTENANCE" = "true" ]; then
            echo "SAFE_ABORT: Preserving pre-existing maintenance mode state." >&2
        else
            echo "SAFE_ABORT: Preliminary validation failed prior to maintenance mode. Active state untouched." >&2
            restore_previously_running_workers best_effort || true
            restore_suspended_crontab best_effort || true
        fi
    fi
    if [ "$LOCK_ACQUIRED" = "true" ]; then
        flock -u 8 2>/dev/null || true
    fi
    exit "$EXIT_CODE"
}
trap cleanup EXIT INT TERM

# 1. Mandatory common deployment lock
mkdir -p "$LOCK_DIR"
chmod 700 "$LOCK_DIR"
if ! command -v flock >/dev/null 2>&1; then
    echo "ROLLBACK_ABORT: Mandatory utility 'flock' is missing." >&2
    exit 40
fi
exec 8>"$LOCK_FILE"
if ! flock -n 8; then
    echo "ROLLBACK_ABORT: Another deployment, backup, rehearsal, or rollback is currently active." >&2
    exit 40
fi
LOCK_ACQUIRED="true"
echo "ROLLBACK_LOCK_ACQUIRED: Lock=$LOCK_FILE PID=$$"

echo "======================================================================"
echo "ORDO DEALS V2.0.0 PRODUCTION APPLICATION ROLLBACK (STEP 15.27)"
echo "Timestamp: $(date -u +"%Y-%m-%dT%H:%M:%SZ")"
echo "Target Release: $TARGET_PREV_RELEASE ($TARGET_PREV_SHA)"
echo "Mode: Application-Only Atomic Reversion (ZERO Destructive DB Rollback)"
echo "======================================================================"

# 2. Verify authorized service binaries
ROLLBACK_STEP="VERIFY_AUTHORIZED_SERVICE_BINARIES"
if [ ! -x /usr/sbin/service ] || [ ! -x /usr/bin/supervisorctl ]; then
    echo "ROLLBACK_ABORT: Required service binaries missing." >&2
    exit 40
fi
if ! sudo -n /usr/bin/supervisorctl status >/dev/null 2>&1; then
    echo "ROLLBACK_ABORT: Authorized passwordless 'sudo -n /usr/bin/supervisorctl status' unavailable." >&2
    exit 40
fi

# 3. Verify target baseline release identity
ROLLBACK_STEP="VERIFY_TARGET_RELEASE"
if [ ! -d "$PREV_RELEASE_DIR" ]; then
    echo "ROLLBACK_ABORT: Target baseline release missing: $PREV_RELEASE_DIR" >&2
    exit 41
fi
PREV_SHA=$(git -C "$PREV_RELEASE_DIR" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
if [ "$PREV_SHA" != "$TARGET_PREV_SHA" ]; then
    echo "ROLLBACK_ABORT: Target release SHA [$PREV_SHA] != expected [$TARGET_PREV_SHA]." >&2
    exit 42
fi

# 4. Verify active release matches exact Deals candidate SHA & Tree
ROLLBACK_STEP="VERIFY_CURRENT_RELEASE_IDENTITY"
CURRENT_ACTIVE_PATH=$(readlink -f "${SITE_DIR}/current" || true)
if [ -z "$CURRENT_ACTIVE_PATH" ] || [ ! -d "$CURRENT_ACTIVE_PATH" ]; then
    echo "ROLLBACK_ABORT: Active symlink invalid: ${SITE_DIR}/current" >&2
    exit 43
fi
if [ "$CURRENT_ACTIVE_PATH" = "$PREV_RELEASE_DIR" ]; then
    echo "ROLLBACK_ABORT: Production is already running target release $TARGET_PREV_RELEASE." >&2
    exit 44
fi
CURRENT_ACTIVE_SHA=$(git -C "$CURRENT_ACTIVE_PATH" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
CURRENT_ACTIVE_TREE=$(git -C "$CURRENT_ACTIVE_PATH" rev-parse 'HEAD^{tree}' 2>/dev/null || echo "UNKNOWN")
if [ "$CURRENT_ACTIVE_SHA" != "$EXPECTED_CANDIDATE_SHA" ] || [ "$CURRENT_ACTIVE_TREE" != "$EXPECTED_CANDIDATE_TREE" ]; then
    echo "ROLLBACK_ABORT: Active release mismatch (SHA=$CURRENT_ACTIVE_SHA Tree=$CURRENT_ACTIVE_TREE)." >&2
    exit 45
fi

# 5. Require empirical compatibility evidence bound to baseline, candidate, AND live migrated schema fingerprint
ROLLBACK_STEP="VERIFY_COMPATIBILITY_EVIDENCE_AND_SCHEMA_FINGERPRINT"
COMPATIBILITY_FILE="${BACKUP_DIR}/rehearsal_compatibility_${EXPECTED_CANDIDATE_SHA}.env"
if [ ! -f "$COMPATIBILITY_FILE" ]; then
    echo "ROLLBACK_ABORT: Compatibility certificate missing at $COMPATIBILITY_FILE." >&2
    exit 46
fi
# shellcheck disable=SC1090
source "$COMPATIBILITY_FILE"
if [ "${COMPATIBILITY_STATUS:-}" != "PASS" ] \
    || [ "${CANDIDATE_SHA:-}" != "$EXPECTED_CANDIDATE_SHA" ] \
    || [ "${CANDIDATE_TREE:-}" != "$EXPECTED_CANDIDATE_TREE" ] \
    || [ "${PREVIOUS_RELEASE_ID:-}" != "$TARGET_PREV_RELEASE" ] \
    || [ "${PREVIOUS_RELEASE_SHA:-}" != "$TARGET_PREV_SHA" ] \
    || [ -z "${MIGRATED_SCHEMA_FINGERPRINT:-}" ]; then
    echo "ROLLBACK_ABORT: Compatibility evidence does not match locked baseline/candidate/schema identities." >&2
    exit 47
fi

# Verify live database schema fingerprint matches certified migrated schema fingerprint
DB_CREDS_JSON=$(SHARED_ENV_PATH="$SHARED_ENV" php -r '
    $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $env = [];
    foreach ($lines ?: [] as $line) {
        $trim = trim($line);
        if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
        [$k, $v] = explode("=", $trim, 2);
        $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'\''");
    }
    echo json_encode([
        "host" => $env["DB_HOST"] ?? "127.0.0.1",
        "port" => (string)($env["DB_PORT"] ?? "3306"),
        "database" => $env["DB_DATABASE"] ?? "",
        "username" => $env["DB_USERNAME"] ?? "",
        "password" => $env["DB_PASSWORD"] ?? "",
    ]);
')
DB_HOST=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["host"];')
DB_PORT=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["port"];')
DB_NAME=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["database"];')
DB_USER=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["username"];')
DB_PASS=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["password"];')

if [ "$DB_NAME" != "$EXPECTED_SOURCE_DB" ]; then
    echo "ROLLBACK_ABORT: Resolved DB_DATABASE '$DB_NAME' != expected '$EXPECTED_SOURCE_DB'." >&2
    exit 48
fi

LIVE_SCHEMA_FP=$(compute_canonical_schema_fingerprint "$DB_HOST" "$DB_PORT" "$DB_USER" "$DB_PASS" "$DB_NAME")

if [ "$LIVE_SCHEMA_FP" != "$MIGRATED_SCHEMA_FINGERPRINT" ]; then
    echo "ROLLBACK_ABORT: Live canonical schema fingerprint ($LIVE_SCHEMA_FP) != certified compatibility fingerprint ($MIGRATED_SCHEMA_FINGERPRINT)!" >&2
    exit 49
fi
echo "COMPATIBILITY_AND_SCHEMA_VERIFIED: Live canonical schema (tables+columns+indexes+FKs) matches certified fingerprint ($LIVE_SCHEMA_FP)."

# 6. Preserve pre-existing maintenance state & enter maintenance with non-hardcoded secret
ROLLBACK_STEP="ENTER_MAINTENANCE_AND_STOP_RUNNING_WORKERS"
if [ -f "${SHARED_STORAGE}/framework/down" ]; then
    PREEXISTING_MAINTENANCE="true"
    echo "MAINTENANCE_STATE: Pre-existing maintenance mode detected; will be preserved."
else
    PREEXISTING_MAINTENANCE="false"
    BYPASS_SECRET=$(openssl rand -hex 24)
    printf '%s\n' "$BYPASS_SECRET" > "$MAINT_SECRET_FILE"
    chmod 600 "$MAINT_SECRET_FILE"
    cd "$CURRENT_ACTIVE_PATH"
    php artisan down --render="errors::503" --secret="$BYPASS_SECRET"
    unset BYPASS_SECRET
    MAINTENANCE_ENTERED_BY_US="true"
fi

# Suspend ONLY identified ORDO cron queue:work entries during rollback (Step 15.34.6)
suspend_ordo_cron_workers || exit 64

# Stop ONLY previously RUNNING Supervisor workers (never stop-all)
SUP_SNAPSHOT=$(sudo -n /usr/bin/supervisorctl status)
while IFS= read -r line; do
    prog=$(echo "$line" | awk '{print $1}')
    state=$(echo "$line" | awk '{print $2}')
    if [ -n "$prog" ] && [ "$state" = "RUNNING" ]; then
        PREV_RUNNING_WORKERS+=("$prog")
    fi
done <<< "$SUP_SNAPSHOT"

if [ "${#PREV_RUNNING_WORKERS[@]}" -gt 0 ]; then
    WORKERS_STOPPED_BY_US="true"
    for prog in "${PREV_RUNNING_WORKERS[@]}"; do
        sudo -n /usr/bin/supervisorctl stop "$prog"
    done
    WAIT_SECS=0
    STILL_UP=1
    while [ "$WAIT_SECS" -lt 30 ]; do
        STILL_UP=0
        for prog in "${PREV_RUNNING_WORKERS[@]}"; do
            ST=$(sudo -n /usr/bin/supervisorctl status "$prog" 2>/dev/null | awk '{print $2}' || echo "UNKNOWN")
            if [ "$ST" != "STOPPED" ]; then STILL_UP=1; fi
        done
        if [ "$STILL_UP" -eq 0 ]; then break; fi
        sleep 1
        WAIT_SECS=$((WAIT_SECS + 1))
    done
    if [ "$STILL_UP" -ne 0 ]; then
        echo "ROLLBACK_ABORT: Previously running Supervisor workers failed to stop within 30s." >&2
        exit 64
    fi
fi

# Gracefully signal & drain any already-running cron queue workers before symlink reversion (Step 15.34.6)
(cd "$CURRENT_ACTIVE_PATH" && php artisan queue:restart >/dev/null 2>&1) || true
WAIT_SECS=0
while pgrep -f 'artisan (queue:work|queue:listen|horizon)' >/dev/null 2>&1 && [ "$WAIT_SECS" -lt 30 ]; do
    sleep 1
    WAIT_SECS=$((WAIT_SECS + 1))
done
if pgrep -f 'artisan (queue:work|queue:listen|horizon)' >/dev/null 2>&1; then
    echo "ROLLBACK_ABORT: In-flight queue worker process failed to drain within 30s." >&2
    exit 64
fi

echo "DATA_PRESERVATION: Additive schema preserved; ZERO destructive database rollback executed."

# 7. Atomic Symlink Switchback to Previous Release & Identity Recheck
ROLLBACK_STEP="ATOMIC_SYMLINK_REVERSION"
ln -sfn "$PREV_RELEASE_DIR" "${SITE_DIR}/current_tmp"
mv -Tf "${SITE_DIR}/current_tmp" "${SITE_DIR}/current"
SYMLINK_REVERTED="true"

REVERTED_PHYSICAL=$(readlink -f "${SITE_DIR}/current" || true)
REVERTED_SHA=$(git -C "${SITE_DIR}/current" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
if [ "$REVERTED_PHYSICAL" != "$PREV_RELEASE_DIR" ] || [ "$REVERTED_SHA" != "$TARGET_PREV_SHA" ]; then
    echo "ROLLBACK_FAILURE: Post-switchback symlink verification failed ($REVERTED_PHYSICAL / $REVERTED_SHA)." >&2
    exit 69
fi

# 8. Re-cache Configuration, Routes, Views on Baseline Release
ROLLBACK_STEP="RECACHE_PREV_RELEASE"
cd "$PREV_RELEASE_DIR"
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 9. Authorized PHP-FPM Reload & Restore ONLY Previously Running Supervisor Workers (Fail-Closed)
ROLLBACK_STEP="RELOAD_SERVICES"
echo "Reloading PHP-FPM via authorized command: sudo -n /usr/sbin/service php8.5-fpm reload"
if ! sudo -n /usr/sbin/service php8.5-fpm reload; then
    echo "ROLLBACK_FAILURE: Authorized PHP-FPM reload command failed!" >&2
    exit 75
fi
restore_previously_running_workers strict || exit 76

# 10. Bring Application Online ONLY if this rollback entered maintenance mode
ROLLBACK_STEP="BRING_APPLICATION_ONLINE"
if [ "$PREEXISTING_MAINTENANCE" = "false" ]; then
    cd "$PREV_RELEASE_DIR"
    php artisan up
    MAINTENANCE_ENTERED_BY_US="false"
fi

# 11. Post-Rollback Health Verification
ROLLBACK_STEP="POST_ROLLBACK_HEALTHCHECK"
sleep 2
if [ "$PREEXISTING_MAINTENANCE" = "false" ]; then
    HTTP_CODE=$(curl -fsSIL --max-time 15 -o /dev/null -w "%{http_code}" "https://ordo.jknc.io" || echo "FAIL")
    LOGIN_CODE=$(curl -fsSI --max-time 10 -o /dev/null -w "%{http_code}" "https://ordo.jknc.io/login" || echo "FAIL")
    if [ "$HTTP_CODE" != "200" ] || [ "$LOGIN_CODE" != "200" ]; then
        echo "ROLLBACK_FAILURE: Health check failed (/ -> $HTTP_CODE, /login -> $LOGIN_CODE)." >&2
        exit 70
    fi
fi

# 12. Restore exact preserved original crontab ONLY after rollback health verification PASSES (Step 15.34.6)
ROLLBACK_STEP="RESTORE_ORIGINAL_CRONTAB"
restore_suspended_crontab strict || exit 77

echo "======================================================================"
echo "ROLLBACK_SUCCESSFUL: https://ordo.jknc.io reverted to release $TARGET_PREV_RELEASE"
echo "Baseline SHA:       $TARGET_PREV_SHA"
echo "Schema Fingerprint: $LIVE_SCHEMA_FP (preserved, zero destructive DB restore)"
echo "Health Status:      HTTP 200 OK"
echo "======================================================================"
exit 0
