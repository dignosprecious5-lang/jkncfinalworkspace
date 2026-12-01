#!/usr/bin/env bash
# ==============================================================================
# ORDO JK&C — COMPLETE UPGRADED DEALS V2.0.0 ATOMIC PRODUCTION DEPLOYMENT
# (STEP 15.34.10 FINAL WRITER ISOLATION & RELEASE 84459447 ALIGNMENT)
# Target Site: ordo.jknc.io
# Server: jkandc (Ubuntu 24.04 LTS)
# Site Directory: /home/forge/ordo.jknc.io
# Expected Active Baseline Release: /home/forge/ordo.jknc.io/releases/84459447
# Expected Active Baseline SHA: 9bac901ee6c5abe6891c930dcf1efcd110c8472f
# Existing Verified Forge Candidate: /home/forge/ordo-deals-candidate-bcc2416
# Target Branch: release/deals-v2.0.0
# Target Candidate SHA: d4b56f5affae47b587c513703208e9645bde9e44
# Target Candidate Tree: 6c85fd7bceffbc5233442825ae8775892e69bea4
# Authorized Service Commands:
#   /usr/sbin/service php8.5-fpm reload
#   /usr/bin/supervisorctl status | stop <prog> | start <prog>
# Approved Migration Scope: Explicit 18 Deals V2 migrations (SHA-256 & order verified)
# Deferred Migration:       2026_09_14_170000_create_messaging_provider_foundation
# Conditional Ledger Result: 509 + 18 = 527 entries (actual batch verified dynamically)
# ==============================================================================
set -euo pipefail
umask 077

# ------------------------------------------------------------------------------
# 1. LOCKED IDENTITIES, ALLOWLIST & RUNTIME STATE
# ------------------------------------------------------------------------------
SITE_DIR="${SITE_DIR:-/home/forge/ordo.jknc.io}"
FORGE_CANDIDATE_DIR="${FORGE_CANDIDATE_DIR:-/home/forge/ordo-deals-candidate-bcc2416}"
EXPECTED_PREV_RELEASE="${EXPECTED_PREV_RELEASE:-84459447}"
EXPECTED_PREV_SHA="${EXPECTED_PREV_SHA:-9bac901ee6c5abe6891c930dcf1efcd110c8472f}"
TARGET_SHA="d4b56f5affae47b587c513703208e9645bde9e44"
TARGET_TREE="6c85fd7bceffbc5233442825ae8775892e69bea4"
EXPECTED_FRONTEND_SHA="bd821e3ada760e15fa89978cee5dcc02f3bf49245a4916ee0a7cc7713f849bf3"
EXPECTED_SOURCE_DB="${EXPECTED_SOURCE_DB:-jknc}"
EXPECTED_BASELINE_MIGRATIONS=509
EXPECTED_BASELINE_BATCH=137
MIN_FREE_DISK_KB=1572864
MIN_AVAIL_RAM_MB=300

SHARED_ENV="${SITE_DIR}/.env"
SHARED_STORAGE="${SITE_DIR}/storage"
BACKUP_DIR="${BACKUP_DIR:-/home/forge/ordo-db-backups}"
LOCK_DIR="${LOCK_DIR:-/home/forge/.ordo_locks}"
LOCK_FILE="${LOCK_DIR}/ordo_production_deploy.lock"
MAINT_SECRET_FILE="${LOCK_DIR}/last_maintenance_bypass.secret"
OCR_TESSERACT="/home/forge/ocr-bin/tesseract"
OCR_POPPLER="/home/forge/ocr-bin/pdftoppm"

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

DEPLOY_STEP="INIT"
LOCK_ACQUIRED="false"
NEW_RELEASE_DIR=""
CREATED_RELEASE_DIR="false"
PREEXISTING_MAINTENANCE="false"
MAINTENANCE_ENTERED_BY_US="false"
WORKERS_STOPPED_BY_US="false"
WORKERS_RESTORED_BY_US="false"
CRONTAB_SUSPENDED_BY_US="false"
CRON_OP_ID="deploy_$(date -u +%Y%m%dT%H%M%SZ)_$$"
CRONTAB_BACKUP_FILE="${LOCK_DIR}/ordo_crontab_backup_${CRON_OP_ID}.cron"
CRONTAB_SUSPENDED_FILE="${LOCK_DIR}/ordo_crontab_suspended_${CRON_OP_ID}.cron"
CRONTAB_BACKUP_LATEST="${LOCK_DIR}/ordo_crontab_latest_backup.cron"
CRONTAB_SHA_LATEST="${LOCK_DIR}/ordo_crontab_latest_backup.sha256"
ORIG_CRONTAB_SHA=""
SUSPENDED_CRONTAB_SHA=""
SCHEMA_MUTATION_STARTED="false"
SYMLINK_ACTIVATED="false"
QUIESCED_BACKUP_PATH=""
QUIESCED_BACKUP_SHA=""
QUIESCED_RECOVERY_EVIDENCE="${BACKUP_DIR}/quiesced_recovery_evidence_${TARGET_SHA}.env"
EMERGENCY_SECRET_FILE="${LOCK_DIR}/emergency_deploy_containment.secret"
ACTIVE_PHYSICAL=""
PREV_RUNNING_WORKERS=()
PROD_DB_HOST=""
PROD_DB_PORT=""
PROD_DB_NAME=""
PROD_DB_USER=""
PROD_DB_PASS=""
RECOV_VERIFY_DB=""
RECOV_VERIFY_USER=""
RECOV_HOST_GRANT=""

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

# Deterministic non-PII value-level SHA-256 fingerprint across critical existing records (F05/F06)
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

cleanup_recovery_verify_resources() {
    if [ -n "$PROD_DB_HOST" ] && [ -n "$PROD_DB_USER" ]; then
        if [ -n "$RECOV_VERIFY_DB" ] && [[ "$RECOV_VERIFY_DB" =~ ^ordorecov[a-zA-Z0-9]+$ ]]; then
            MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -e \
                "DROP DATABASE IF EXISTS \`${RECOV_VERIFY_DB}\`;" 2>/dev/null || true
            RECOV_VERIFY_DB=""
        fi
        if [ -n "$RECOV_VERIFY_USER" ] && [[ "$RECOV_VERIFY_USER" =~ ^ordorec[a-zA-Z0-9]+$ ]] && [ -n "$RECOV_HOST_GRANT" ]; then
            MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -e \
                "DROP USER IF EXISTS '${RECOV_VERIFY_USER}'@'${RECOV_HOST_GRANT}'; FLUSH PRIVILEGES;" 2>/dev/null || true
            RECOV_VERIFY_USER=""
        fi
    fi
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
            echo "DEPLOYMENT_ABORT: One or more previously running Supervisor workers failed to restart!" >&2
            return 76
        fi
    fi
    return 0
}

# Reversible suspension & exact restoration of ONLY identified ORDO cron queue:work entries (F08/F09)
suspend_ordo_cron_workers() {
    if ! command -v crontab >/dev/null 2>&1; then
        echo "DEPLOYMENT_ABORT: Mandatory utility 'crontab' is missing; cannot suspend cron queue workers." >&2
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
            echo "DEPLOYMENT_ABORT: F08 fail-closed — 'crontab -l' failed unexpectedly (rc=${raw_rc}: ${err_summary:-UNKNOWN}); refusing to treat as empty crontab!" >&2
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

    local match_count
    match_count=$(echo "$parse_out" | awk -F'|' '{print $1}' | cut -d'=' -f2)
    echo "CRON_QUEUE_WORKER_INSPECTION: ${parse_out} | orig_sha=${ORIG_CRONTAB_SHA}"

    if [ "${match_count:-0}" -gt 0 ]; then
        cp "$CRONTAB_BACKUP_FILE" "$CRONTAB_BACKUP_LATEST"
        chmod 600 "$CRONTAB_BACKUP_LATEST"
        printf '%s  %s\n' "$ORIG_CRONTAB_SHA" "$CRONTAB_BACKUP_FILE" > "$CRONTAB_SHA_LATEST"
        chmod 600 "$CRONTAB_SHA_LATEST"

        if ! crontab "$CRONTAB_SUSPENDED_FILE"; then
            echo "DEPLOYMENT_ABORT: Failed to install suspended crontab!" >&2
            return 64
        fi
        CRONTAB_SUSPENDED_BY_US="true"

        local active_remaining
        active_remaining=$( { crontab -l 2>/dev/null || true; } | { grep -Ev '^\s*#' || true; } | { grep -cE "(${SITE_DIR}|ordo\.jknc\.io).*artisan[[:space:]]+queue:(work|listen)" || true; } )
        if [ "${active_remaining:-0}" -ne 0 ]; then
            echo "DEPLOYMENT_ABORT: Active ORDO cron queue:work entry still present after suspension!" >&2
            return 64
        fi
        SUSPENDED_CRONTAB_SHA=$(crontab -l 2>/dev/null | sha256sum | awk '{print $1}')
        echo "CRON_WORKER_SUSPENDED: Suspended ${match_count} ORDO queue:work cron entry(ies) (orig_sha=${ORIG_CRONTAB_SHA}, susp_sha=${SUSPENDED_CRONTAB_SHA}, backup=${CRONTAB_BACKUP_FILE})."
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

# Active post-activation failure containment (F01 + Step 15.34.6 cron containment)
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
    cleanup_recovery_verify_resources || true
    if [ "$EXIT_CODE" -ne 0 ]; then
        echo "======================================================================" >&2
        echo "DEPLOYMENT_HALTED: Failed at step [$DEPLOY_STEP] (exit code $EXIT_CODE)." >&2
        if [ "$SCHEMA_MUTATION_STARTED" = "true" ] && [ "$SYMLINK_ACTIVATED" = "false" ]; then
            echo "PARTIAL_MIGRATION_RECOVERY_REQUIRED (PRE-ACTIVATION):" >&2
            enforce_emergency_containment
            echo "  - Live schema migration started BEFORE symlink activation." >&2
            echo "  - Production symlink remains on release ${EXPECTED_PREV_RELEASE}." >&2
            echo "  - NEVER perform automatic destructive database restoration." >&2
            echo "  - Tested quiesced recovery backup: ${QUIESCED_BACKUP_PATH:-UNKNOWN}" >&2
            echo "  - Tested recovery backup SHA-256:  ${QUIESCED_BACKUP_SHA:-UNKNOWN}" >&2
            echo "  - Recovery evidence file:          ${QUIESCED_RECOVERY_EVIDENCE}" >&2
            echo "  - Next operator steps:" >&2
            echo "      1. Audit live ledger: SELECT id,migration,batch FROM jknc.migrations WHERE batch > ${EXPECTED_BASELINE_BATCH};" >&2
            echo "      2. Decide between forward-remediation or authorized manual restore from verified quiesced backup." >&2
            echo "      3. Only exit maintenance mode & restart workers after schema/app consistency is verified." >&2
        elif [ "$SCHEMA_MUTATION_STARTED" = "true" ] && [ "$SYMLINK_ACTIVATED" = "true" ]; then
            echo "POST_ACTIVATION_FAILURE: Actively restoring maintenance mode and stopping owned workers..." >&2
            enforce_emergency_containment
            echo "  - Symlink is active on ${NEW_RELEASE_DIR:-UNKNOWN} with migrated schema." >&2
            echo "  - Evaluate DEALS-V2-FORGE-ROLLBACK.sh for zero-data-loss application reversion." >&2
            echo "  - Tested quiesced backup preserved at: ${QUIESCED_BACKUP_PATH:-UNKNOWN}" >&2
        else
            if [ "$MAINTENANCE_ENTERED_BY_US" = "true" ] && [ "$PREEXISTING_MAINTENANCE" = "false" ]; then
                echo "SAFE_ABORT: Zero live schema changes applied. Exiting maintenance mode entered by this run..." >&2
                if [ -n "$ACTIVE_PHYSICAL" ] && [ -d "$ACTIVE_PHYSICAL" ]; then
                    (cd "$ACTIVE_PHYSICAL" && php artisan up 2>/dev/null) || true
                fi
            elif [ "$PREEXISTING_MAINTENANCE" = "true" ]; then
                echo "SAFE_ABORT: Preserving pre-existing maintenance mode state." >&2
            else
                echo "SAFE_ABORT: Failed prior to maintenance mode. Production undisturbed." >&2
            fi
            restore_previously_running_workers best_effort || true
            restore_suspended_crontab best_effort || true
            if [ "$CREATED_RELEASE_DIR" = "true" ] && [ -n "$NEW_RELEASE_DIR" ] && [ -d "$NEW_RELEASE_DIR" ] && [ -O "$NEW_RELEASE_DIR" ]; then
                echo "CLEANUP_OWNED_RELEASE: Removing incomplete release directory $NEW_RELEASE_DIR" >&2
                rm -rf "$NEW_RELEASE_DIR" || true
            fi
        fi
        echo "======================================================================" >&2
    fi
    if [ "$LOCK_ACQUIRED" = "true" ]; then
        flock -u 8 2>/dev/null || true
    fi
    exit "$EXIT_CODE"
}
trap cleanup EXIT INT TERM

# ------------------------------------------------------------------------------
# 2. MANDATORY EXCLUSIVE LOCK ACQUISITION
# ------------------------------------------------------------------------------
mkdir -p "$LOCK_DIR"
chmod 700 "$LOCK_DIR"
if ! command -v flock >/dev/null 2>&1; then
    echo "DEPLOYMENT_ABORT: Mandatory utility 'flock' is missing." >&2
    exit 40
fi
exec 8>"$LOCK_FILE"
if ! flock -n 8; then
    echo "DEPLOYMENT_ABORT: Another deployment, backup, rehearsal, or rollback is currently active." >&2
    exit 40
fi
LOCK_ACQUIRED="true"
echo "DEPLOYMENT_LOCK_ACQUIRED: Lock=$LOCK_FILE PID=$$ Host=$(hostname) User=$(whoami)"

# ------------------------------------------------------------------------------
# 3. VERIFY REHEARSAL, COMPATIBILITY & BACKUP EVIDENCE
# ------------------------------------------------------------------------------
DEPLOY_STEP="VERIFY_REHEARSAL_AND_COMPATIBILITY_EVIDENCE"
echo "=== STEP 1: VERIFYING REHEARSAL, COMPATIBILITY & BACKUP EVIDENCE ==="

REHEARSAL_EVIDENCE="${BACKUP_DIR}/rehearsal_evidence_${TARGET_SHA}.env"
COMPAT_EVIDENCE="${BACKUP_DIR}/rehearsal_compatibility_${TARGET_SHA}.env"

if [ ! -f "$REHEARSAL_EVIDENCE" ] || [ ! -f "$COMPAT_EVIDENCE" ]; then
    echo "DEPLOYMENT_ABORT: Required rehearsal or compatibility evidence missing for $TARGET_SHA." >&2
    echo "Run DEALS-V2-FORGE-ISOLATED-REHEARSAL.sh before deploying." >&2
    exit 41
fi

# shellcheck disable=SC1090
source "$REHEARSAL_EVIDENCE"
REH_SCHEMA_FP="${MIGRATED_SCHEMA_FINGERPRINT:-}"
REH_BACKUP_PATH="${VERIFIED_BACKUP_PATH:-}"
REH_BACKUP_SHA="${VERIFIED_BACKUP_SHA:-}"

if [ "${REHEARSAL_STATUS:-}" != "PASS" ] \
    || [ "${CANDIDATE_SHA:-}" != "$TARGET_SHA" ] \
    || [ "${CANDIDATE_TREE:-}" != "$TARGET_TREE" ] \
    || [ "${BASELINE_RELEASE_ID:-}" != "$EXPECTED_PREV_RELEASE" ] \
    || [ "${BASELINE_SHA:-}" != "$EXPECTED_PREV_SHA" ] \
    || [ "${DEFERRED_MESSENGER_PENDING:-}" != "true" ] \
    || [ -z "$REH_SCHEMA_FP" ]; then
    echo "DEPLOYMENT_ABORT: Rehearsal evidence integrity check failed." >&2
    exit 42
fi

# shellcheck disable=SC1090
source "$COMPAT_EVIDENCE"
if [ "${COMPATIBILITY_STATUS:-}" != "PASS" ] \
    || [ "${CANDIDATE_SHA:-}" != "$TARGET_SHA" ] \
    || [ "${PREVIOUS_RELEASE_ID:-}" != "$EXPECTED_PREV_RELEASE" ] \
    || [ "${PREVIOUS_RELEASE_SHA:-}" != "$EXPECTED_PREV_SHA" ] \
    || [ "${MIGRATED_SCHEMA_FINGERPRINT:-}" != "$REH_SCHEMA_FP" ]; then
    echo "DEPLOYMENT_ABORT: Backward compatibility evidence validation failed." >&2
    exit 42
fi

if [ -z "$REH_BACKUP_PATH" ] || [ ! -f "$REH_BACKUP_PATH" ]; then
    echo "DEPLOYMENT_ABORT: Verified backup archive missing: ${REH_BACKUP_PATH:-NONE}" >&2
    exit 47
fi
RECOMPUTED_BACKUP_SHA=$(sha256sum "$REH_BACKUP_PATH" | awk '{print $1}')
if [ "$RECOMPUTED_BACKUP_SHA" != "$REH_BACKUP_SHA" ]; then
    echo "DEPLOYMENT_ABORT: Backup SHA-256 mismatch ($RECOMPUTED_BACKUP_SHA != $REH_BACKUP_SHA)." >&2
    exit 48
fi
echo "EVIDENCE_VALIDATED: Rehearsal=PASS Compat=PASS SchemaFP=$REH_SCHEMA_FP BackupSHA=$RECOMPUTED_BACKUP_SHA"

# ------------------------------------------------------------------------------
# 4. RESOURCE HEADROOM & AUTHORIZED SERVICE COMMAND AUDIT
# ------------------------------------------------------------------------------
DEPLOY_STEP="VALIDATE_RESOURCES_AND_SUDO"
echo "=== STEP 2: VALIDATING DISK, RAM & AUTHORIZED FORGE SERVICE COMMANDS ==="

FREE_DISK_KB=$(df -k / | awk 'NR==2 {print $4}')
FREE_DISK_MB=$((FREE_DISK_KB / 1024))
AVAIL_RAM_MB=$(free -m | awk 'NR==2 {print $7}')
echo "RESOURCE_AUDIT: Free Disk=${FREE_DISK_MB}MiB | Available RAM=${AVAIL_RAM_MB}MiB"

if [ "$FREE_DISK_KB" -lt "$MIN_FREE_DISK_KB" ]; then
    echo "DEPLOYMENT_ABORT: Free disk (${FREE_DISK_MB}MiB) < 1536MiB strict threshold." >&2
    exit 43
fi
if [ "$AVAIL_RAM_MB" -lt "$MIN_AVAIL_RAM_MB" ]; then
    echo "DEPLOYMENT_ABORT: Available RAM (${AVAIL_RAM_MB}MiB) < ${MIN_AVAIL_RAM_MB}MiB strict threshold." >&2
    exit 44
fi

if [ ! -x /usr/sbin/service ] || [ ! -x /usr/bin/supervisorctl ]; then
    echo "DEPLOYMENT_ABORT: Required service binaries (/usr/sbin/service or /usr/bin/supervisorctl) missing." >&2
    exit 44
fi
if ! sudo -n /usr/bin/supervisorctl status >/dev/null 2>&1; then
    echo "DEPLOYMENT_ABORT: Authorized passwordless 'sudo -n /usr/bin/supervisorctl status' failed." >&2
    exit 44
fi

# ------------------------------------------------------------------------------
# 5. VERIFY ACTIVE PRODUCTION BASELINE & EXISTING FORGE CANDIDATE
# ------------------------------------------------------------------------------
DEPLOY_STEP="VERIFY_PRODUCTION_AND_CANDIDATE_IDENTITY"
echo "=== STEP 3: VERIFYING PRODUCTION BASELINE & FORGE CANDIDATE ==="

ACTIVE_PHYSICAL=$(readlink -f "${SITE_DIR}/current" || true)
if [ "$ACTIVE_PHYSICAL" != "${SITE_DIR}/releases/${EXPECTED_PREV_RELEASE}" ]; then
    echo "DEPLOYMENT_ABORT: Active release [$ACTIVE_PHYSICAL] != expected [${SITE_DIR}/releases/${EXPECTED_PREV_RELEASE}]." >&2
    exit 45
fi
ACTIVE_SHA=$(git -C "$ACTIVE_PHYSICAL" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
if [ "$ACTIVE_SHA" != "$EXPECTED_PREV_SHA" ]; then
    echo "DEPLOYMENT_ABORT: Active SHA [$ACTIVE_SHA] != expected [$EXPECTED_PREV_SHA]." >&2
    exit 46
fi

if [ ! -f "$SHARED_ENV" ] || [ ! -d "$SHARED_STORAGE" ] || [ -L "$SHARED_STORAGE" ]; then
    echo "DEPLOYMENT_ABORT: Shared .env or storage directory invalid." >&2
    exit 49
fi
if [ ! -x "$OCR_TESSERACT" ] || [ ! -x "$OCR_POPPLER" ]; then
    echo "DEPLOYMENT_ABORT: Preserved OCR binaries missing in /home/forge/ocr-bin/." >&2
    exit 51
fi

if [ ! -d "$FORGE_CANDIDATE_DIR" ]; then
    echo "DEPLOYMENT_ABORT: Existing Forge candidate missing at $FORGE_CANDIDATE_DIR (redundant remote clone forbidden)." >&2
    exit 52
fi
CAND_SHA=$(git -C "$FORGE_CANDIDATE_DIR" rev-parse HEAD 2>/dev/null || echo "UNKNOWN")
CAND_TREE=$(git -C "$FORGE_CANDIDATE_DIR" rev-parse 'HEAD^{tree}' 2>/dev/null || echo "UNKNOWN")
if [ "$CAND_SHA" != "$TARGET_SHA" ] || [ "$CAND_TREE" != "$TARGET_TREE" ]; then
    echo "DEPLOYMENT_ABORT: Forge candidate mismatch (SHA=$CAND_SHA Tree=$CAND_TREE)." >&2
    exit 53
fi
echo "IDENTITIES_VERIFIED: Prod=${EXPECTED_PREV_RELEASE}(${ACTIVE_SHA}) | Candidate=${FORGE_CANDIDATE_DIR}(${CAND_SHA})"

# ------------------------------------------------------------------------------
# 6. STAGE UNIQUE RELEASE DIRECTORY & INSTALL DEPENDENCIES BEFORE BINDING PROD RESOURCES
# ------------------------------------------------------------------------------
DEPLOY_STEP="STAGE_RELEASE_BEFORE_BINDING"
echo "=== STEP 4: STAGING UNIQUE RELEASE & VERIFYING DEPENDENCIES (PRE-BIND) ==="

RELEASE_TS=$(date -u +"%Y%m%d%H%M%S")
NEW_RELEASE_DIR=$(mktemp -d "${SITE_DIR}/releases/deals_${RELEASE_TS}_XXXXXX")
chmod 755 "$NEW_RELEASE_DIR"
CREATED_RELEASE_DIR="true"
echo "STAGING_RELEASE_DIR: $NEW_RELEASE_DIR"

# Reuse existing verified Forge candidate locally (zero redundant remote clone)
rmdir "$NEW_RELEASE_DIR"
git clone --local --no-hardlinks --quiet "$FORGE_CANDIDATE_DIR" "$NEW_RELEASE_DIR"
cd "$NEW_RELEASE_DIR"

STAGED_SHA=$(git rev-parse HEAD)
STAGED_TREE=$(git rev-parse 'HEAD^{tree}')
if [ "$STAGED_SHA" != "$TARGET_SHA" ] || [ "$STAGED_TREE" != "$TARGET_TREE" ]; then
    echo "DEPLOYMENT_ABORT: Staged release identity mismatch (SHA=$STAGED_SHA Tree=$STAGED_TREE)." >&2
    exit 54
fi

# Validate exact 18 approved Deals migration files + 1 deferred Messenger file BEFORE binding prod .env
MIGRATION_PATHS_ARGS=()
APPROVED_NAMES=()
PREV_NAME=""
for entry in "${APPROVED_18_MANIFEST[@]}"; do
    MIG_NAME="${entry%%|*}"
    MIG_EXP_SHA="${entry##*|}"
    MIG_FILE="${NEW_RELEASE_DIR}/database/migrations/${MIG_NAME}.php"
    if [ ! -f "$MIG_FILE" ]; then
        echo "DEPLOYMENT_ABORT: Approved migration missing in staged release: $MIG_NAME" >&2
        exit 54
    fi
    ACTUAL_SHA=$(sha256sum "$MIG_FILE" | awk '{print $1}')
    if [ "$ACTUAL_SHA" != "$MIG_EXP_SHA" ]; then
        echo "DEPLOYMENT_ABORT: Migration SHA-256 mismatch for $MIG_NAME." >&2
        exit 54
    fi
    if [ -n "$PREV_NAME" ] && [[ ! "$MIG_NAME" > "$PREV_NAME" ]]; then
        echo "DEPLOYMENT_ABORT: Migration order violated at $MIG_NAME." >&2
        exit 54
    fi
    PREV_NAME="$MIG_NAME"
    APPROVED_NAMES+=("$MIG_NAME")
    MIGRATION_PATHS_ARGS+=(--path="database/migrations/${MIG_NAME}.php")
done

DEFERRED_FILE="${NEW_RELEASE_DIR}/database/migrations/${DEFERRED_MESSENGER_MIGRATION}.php"
if [ ! -f "$DEFERRED_FILE" ] || [ "$(sha256sum "$DEFERRED_FILE" | awk '{print $1}')" != "$DEFERRED_MESSENGER_SHA" ]; then
    echo "DEPLOYMENT_ABORT: Deferred Messenger migration missing or hash mismatch." >&2
    exit 54
fi
echo "STAGED_MIGRATION_MANIFEST_VERIFIED: 18 approved + 1 deferred verified by SHA-256 & order."

# Install/verify vendor dependencies BEFORE binding production .env or storage
ACTIVE_LOCK_SHA=$(sha256sum "${ACTIVE_PHYSICAL}/composer.lock" | awk '{print $1}')
STAGED_LOCK_SHA=$(sha256sum "${NEW_RELEASE_DIR}/composer.lock" | awk '{print $1}')
if [ "$ACTIVE_LOCK_SHA" = "$STAGED_LOCK_SHA" ] && [ -f "${ACTIVE_PHYSICAL}/vendor/autoload.php" ]; then
    echo "composer.lock identical to active release ($STAGED_LOCK_SHA); copying verified vendor and optimizing autoloader..."
    cp -a "${ACTIVE_PHYSICAL}/vendor" "${NEW_RELEASE_DIR}/vendor"
    composer dump-autoload --no-dev --optimize --no-interaction --quiet
else
    echo "Installing composer dependencies..."
    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet
fi
if [ ! -f "${NEW_RELEASE_DIR}/vendor/autoload.php" ]; then
    echo "DEPLOYMENT_ABORT: vendor/autoload.php missing after dependency preparation." >&2
    exit 55
fi

# Verify and extract pre-built frontend artifact BEFORE binding production .env/storage
FRONTEND_ARCHIVE=""
for loc in "/home/forge/ordo-build-artifacts/deals-v2-frontend-build-bcc2416.tar.gz" "/home/forge/deals-v2-frontend-build-bcc2416.tar.gz"; do
    if [ -f "$loc" ]; then
        FRONTEND_ARCHIVE="$loc"
        break
    fi
done
if [ -z "$FRONTEND_ARCHIVE" ]; then
    echo "DEPLOYMENT_ABORT: Pre-built frontend archive not found." >&2
    exit 55
fi
ACTUAL_FRONTEND_SHA=$(sha256sum "$FRONTEND_ARCHIVE" | awk '{print $1}')
if [ "$ACTUAL_FRONTEND_SHA" != "$EXPECTED_FRONTEND_SHA" ]; then
    echo "DEPLOYMENT_ABORT: Frontend archive SHA-256 mismatch ($ACTUAL_FRONTEND_SHA != $EXPECTED_FRONTEND_SHA)." >&2
    exit 56
fi
rm -rf "${NEW_RELEASE_DIR}/public/build"
tar -xzf "$FRONTEND_ARCHIVE" -C "${NEW_RELEASE_DIR}/public/"

MANIFEST_FILE="${NEW_RELEASE_DIR}/public/build/manifest.json"
if [ ! -f "$MANIFEST_FILE" ]; then
    echo "DEPLOYMENT_ABORT: Vite manifest missing at $MANIFEST_FILE." >&2
    exit 57
fi
for entry in "resources/css/app.css" "resources/css/transmittal.css" "resources/js/app.js" "resources/js/transmittal.js" "resources/js/transmittal-v2-file-tools.js"; do
    ASSET_REL=$(MF="$MANIFEST_FILE" ENT="$entry" php -r '$m=json_decode(file_get_contents(getenv("MF")),true); echo $m[getenv("ENT")]["file"] ?? "";')
    if [ -z "$ASSET_REL" ] || [ ! -f "${NEW_RELEASE_DIR}/public/build/${ASSET_REL}" ]; then
        echo "DEPLOYMENT_ABORT: Required Vite asset missing: $entry -> public/build/${ASSET_REL}" >&2
        exit 58
    fi
done
echo "DEPENDENCIES_AND_FRONTEND_VERIFIED: Composer vendor & all 5 Vite entries verified prior to binding prod resources."

# Bind shared production .env and storage AFTER dependencies & frontend are verified
if [ -d "${NEW_RELEASE_DIR}/storage" ] && [ ! -L "${NEW_RELEASE_DIR}/storage" ]; then
    rm -rf "${NEW_RELEASE_DIR}/storage"
fi
ln -sfn "$SHARED_ENV" "${NEW_RELEASE_DIR}/.env"
ln -sfn "$SHARED_STORAGE" "${NEW_RELEASE_DIR}/storage"

# ------------------------------------------------------------------------------
# 7. EXPLICIT OPERATOR AUTHORIZATION GATE
# ------------------------------------------------------------------------------
DEPLOY_STEP="OPERATOR_AUTHORIZATION_GATE"
if [ "${ORDO_LIVE_DEPLOY_APPROVED:-false}" != "true" ]; then
    echo "DEPLOYMENT_HALTED_SAFETY_GATE: ORDO_LIVE_DEPLOY_APPROVED is not 'true'." >&2
    echo "Staged release verified at $NEW_RELEASE_DIR; refusing to enter maintenance mode." >&2
    exit 62
fi

# ------------------------------------------------------------------------------
# 8. ENTER MAINTENANCE MODE (PRESERVING PRE-EXISTING STATE) & QUIESCE ALL WRITERS
# ------------------------------------------------------------------------------
DEPLOY_STEP="ENTER_MAINTENANCE_AND_QUIESCE_WRITERS"
echo "=== STEP 5: PRESERVING MAINTENANCE STATE & QUIESCING PRODUCTION WRITERS ==="

ACTIVE_RECHECK=$(readlink -f "${SITE_DIR}/current" || true)
if [ "$ACTIVE_RECHECK" != "${SITE_DIR}/releases/${EXPECTED_PREV_RELEASE}" ]; then
    echo "DEPLOYMENT_ABORT: Active release changed unexpectedly prior to maintenance mode!" >&2
    exit 63
fi

if [ -f "${SHARED_STORAGE}/framework/down" ]; then
    PREEXISTING_MAINTENANCE="true"
    if [ "${ORDO_ALLOW_PREEXISTING_MAINTENANCE:-false}" != "true" ]; then
        echo "DEPLOYMENT_ABORT: Pre-existing maintenance file detected (unknown bypass secret risk). Clear maintenance or explicitly set ORDO_ALLOW_PREEXISTING_MAINTENANCE=true after auditing bypass access." >&2
        exit 64
    fi
    echo "MAINTENANCE_STATE: Pre-existing maintenance mode explicitly acknowledged; will be preserved on abort."
else
    PREEXISTING_MAINTENANCE="false"
    BYPASS_SECRET=$(openssl rand -hex 24)
    printf '%s\n' "$BYPASS_SECRET" > "$MAINT_SECRET_FILE"
    chmod 600 "$MAINT_SECRET_FILE"
    cd "$ACTIVE_PHYSICAL"
    php artisan down --render="errors::503" --secret="$BYPASS_SECRET"
    unset BYPASS_SECRET
    MAINTENANCE_ENTERED_BY_US="true"
    echo "MAINTENANCE_ENTERED: Non-hardcoded bypass secret stored privately (mode 0600) at $MAINT_SECRET_FILE"
fi

# Suspend ONLY identified ORDO cron queue:work entries BEFORE draining workers (Step 15.34.6)
suspend_ordo_cron_workers || exit 64

# Identify ONLY previously RUNNING Supervisor workers (never stop-all / restart-all)
SUP_SNAPSHOT=$(sudo -n /usr/bin/supervisorctl status)
while IFS= read -r line; do
    prog=$(echo "$line" | awk '{print $1}')
    state=$(echo "$line" | awk '{print $2}')
    if [ -n "$prog" ] && [ "$state" = "RUNNING" ]; then
        PREV_RUNNING_WORKERS+=("$prog")
    fi
done <<< "$SUP_SNAPSHOT"

if [ "${#PREV_RUNNING_WORKERS[@]}" -gt 0 ]; then
    echo "SUPERVISOR_QUIESCE: Stopping ONLY previously RUNNING workers: ${PREV_RUNNING_WORKERS[*]}"
    WORKERS_STOPPED_BY_US="true"
    for prog in "${PREV_RUNNING_WORKERS[@]}"; do
        sudo -n /usr/bin/supervisorctl stop "$prog"
    done

    WAIT_SECS=0
    MAX_WAIT=30
    STILL_UP=1
    while [ "$WAIT_SECS" -lt "$MAX_WAIT" ]; do
        STILL_UP=0
        for prog in "${PREV_RUNNING_WORKERS[@]}"; do
            ST=$(sudo -n /usr/bin/supervisorctl status "$prog" 2>/dev/null | awk '{print $2}' || echo "UNKNOWN")
            if [ "$ST" != "STOPPED" ]; then
                STILL_UP=1
            fi
        done
        if [ "$STILL_UP" -eq 0 ]; then
            break
        fi
        sleep 1
        WAIT_SECS=$((WAIT_SECS + 1))
    done
    if [ "$STILL_UP" -ne 0 ]; then
        echo "DEPLOYMENT_ABORT: Supervisor workers failed to stop cleanly within ${MAX_WAIT}s timeout!" >&2
        exit 64
    fi
    echo "SUPERVISOR_QUIESCED: All previously running workers confirmed STOPPED."
else
    echo "SUPERVISOR_QUIESCE: Zero RUNNING Supervisor workers detected."
fi

# ENFORCEABLE WRITER FREEZE (F02):
# 1. Verify maintenance file AND active HTTP 503 enforcement blocking web & webhook traffic
if [ ! -f "${SHARED_STORAGE}/framework/down" ]; then
    echo "DEPLOYMENT_ABORT: Maintenance down file missing at ${SHARED_STORAGE}/framework/down; cannot enforce web/webhook freeze." >&2
    exit 64
fi
MAINT_HTTP_PROBE=$(curl -sS --max-time 10 -o /dev/null -w "%{http_code}" "https://ordo.jknc.io" || echo "FAIL")
if [ "$MAINT_HTTP_PROBE" != "503" ]; then
    echo "DEPLOYMENT_ABORT: Public HTTPS probe returned HTTP ${MAINT_HTTP_PROBE} (expected 503 maintenance gate). Web/webhook writer freeze NOT enforced!" >&2
    exit 64
fi
echo "WEB_WEBHOOK_FREEZE_VERIFIED: https://ordo.jknc.io actively returning HTTP 503."

# 2. Verify zero scheduled tasks bypass maintenance mode via evenInMaintenanceMode()
if grep -Eq 'evenInMaintenanceMode\s*\(' "${ACTIVE_PHYSICAL}/bootstrap/app.php" "${ACTIVE_PHYSICAL}/routes/console.php" 2>/dev/null; then
    echo "DEPLOYMENT_ABORT: Scheduled task(s) declare evenInMaintenanceMode(); cannot enforce scheduler writer freeze without cron pause!" >&2
    exit 64
fi

# 3. Signal graceful exit to any already-running cron/queue workers & drain all in-flight writers (Step 15.34.6)
(cd "$ACTIVE_PHYSICAL" && php artisan queue:restart >/dev/null 2>&1) || true
WRITER_PATTERN='artisan (queue:work|queue:listen|schedule:run|schedule:work|horizon|townhall:|reports:|natgov:|activities:|services:|products:|gmail:)'
WAIT_SECS=0
MAX_WAIT=30
while pgrep -f "$WRITER_PATTERN" >/dev/null 2>&1 && [ "$WAIT_SECS" -lt "$MAX_WAIT" ]; do
    sleep 1
    WAIT_SECS=$((WAIT_SECS + 1))
done
if pgrep -f "$WRITER_PATTERN" >/dev/null 2>&1; then
    echo "DEPLOYMENT_ABORT: In-flight queue/scheduler/console writer processes failed to drain gracefully within ${MAX_WAIT}s!" >&2
    exit 64
fi
echo "WORKER_DRAIN_VERIFIED: Zero active queue:work/scheduler/artisan writer processes remain."

# Parse DB credentials securely from shared .env (zero stdout logging of passwords)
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
PROD_DB_HOST=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["host"];')
PROD_DB_PORT=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["port"];')
PROD_DB_NAME=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["database"];')
PROD_DB_USER=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["username"];')
PROD_DB_PASS=$(printf '%s' "$DB_CREDS_JSON" | php -r '$d=json_decode(file_get_contents("php://stdin"),true); echo $d["password"];')

if [ "$PROD_DB_NAME" != "$EXPECTED_SOURCE_DB" ]; then
    echo "DEPLOYMENT_ABORT: DB_DATABASE '$PROD_DB_NAME' != expected '$EXPECTED_SOURCE_DB'." >&2
    exit 64
fi

# 3B. Verify ZERO in-flight (reserved) queue jobs remain in database (Step 15.34.6)
RESERVED_JOBS=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs WHERE reserved_at IS NOT NULL;")
if [ "${RESERVED_JOBS:-1}" -ne 0 ]; then
    echo "DEPLOYMENT_ABORT: Detected ${RESERVED_JOBS} in-flight reserved queue job(s) in '${PROD_DB_NAME}.jobs'; cannot proceed until drained!" >&2
    exit 64
fi
echo "INFLIGHT_JOBS_VERIFIED: 0 reserved jobs in '${PROD_DB_NAME}.jobs'."

# 3C. Authoritative External MySQL access-control & system cron/timer verification (F10/F11/F12)
SYS_CRON_FAIL=0
SYS_CRON_HITS=""
for cp_item in /etc/crontab /etc/cron.d /etc/cron.hourly /etc/cron.daily /etc/cron.weekly /etc/cron.monthly /var/spool/cron/crontabs; do
    [ -e "$cp_item" ] || continue
    if [ ! -r "$cp_item" ]; then
        SYS_CRON_FAIL=1
        SYS_CRON_HITS="${SYS_CRON_HITS} UNREADABLE:${cp_item}"
    elif [ -d "$cp_item" ]; then
        while IFS= read -r -d '' cf; do
            if [ ! -r "$cf" ]; then
                SYS_CRON_FAIL=1
                SYS_CRON_HITS="${SYS_CRON_HITS} UNREADABLE:${cf}"
            elif grep -qEi 'artisan[[:space:]]+(queue:(work|listen)|schedule:(run|work)|horizon|[^[:space:]]+:[^[:space:]]+)' "$cf" 2>/dev/null; then
                SYS_CRON_FAIL=1
                SYS_CRON_HITS="${SYS_CRON_HITS} WRITER:${cf}"
            fi
        done < <(find "$cp_item" -maxdepth 1 -type f -print0 2>/dev/null)
    elif grep -qEi 'artisan[[:space:]]+(queue:(work|listen)|schedule:(run|work)|horizon|[^[:space:]]+:[^[:space:]]+)' "$cp_item" 2>/dev/null; then
        SYS_CRON_FAIL=1
        SYS_CRON_HITS="${SYS_CRON_HITS} WRITER:${cp_item}"
    fi
done
if command -v systemctl >/dev/null 2>&1; then
    if systemctl list-timers --all --no-pager 2>/dev/null | grep -qiE 'ordo|jknc|laravel|artisan|queue'; then
        SYS_CRON_FAIL=1
        SYS_CRON_HITS="${SYS_CRON_HITS} SYSTEMD_TIMER_MATCH"
    fi
fi
if [ "$SYS_CRON_FAIL" -ne 0 ]; then
    echo "DEPLOYMENT_ABORT: F10 system cron/timer writer audit failed closed (${SYS_CRON_HITS})." >&2
    exit 64
fi
echo "SYSTEM_CRON_TIMER_VERIFIED: Zero unexpected Laravel/ORDO system cron or systemd timer writers."

EXT_DB_CONTROL=$(MYSQL_PWD="$PROD_DB_PASS" DB_H="$PROD_DB_HOST" DB_P="$PROD_DB_PORT" DB_U="$PROD_DB_USER" DB_N="$PROD_DB_NAME" php -r '
    try {
        $pdo = new PDO("mysql:host=" . getenv("DB_H") . ";port=" . getenv("DB_P") . ";dbname=" . getenv("DB_N") . ";charset=utf8mb4", getenv("DB_U"), getenv("MYSQL_PWD"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $bind = (string)$pdo->query("SELECT @@bind_address")->fetchColumn();
        $xbind = "DISABLED";
        try { $xbind = (string)$pdo->query("SELECT @@mysqlx_bind_address")->fetchColumn(); } catch (Throwable $e) { $xbind = "DISABLED"; }
        try {
            $rows = $pdo->query("SELECT user, host FROM mysql.user WHERE user NOT LIKE '\''mysql.%'\'' AND host NOT IN ('\''localhost'\'', '\''127.0.0.1'\'', '\''::1'\'')")->fetchAll(PDO::FETCH_NUM);
        } catch (Throwable $e) {
            echo "ERR=UNVERIFIED_MYSQL_USER_PRIVILEGE";
            exit(0);
        }
        $remote = [];
        foreach ($rows as $r) { $remote[] = $r[0] . "@" . $r[1]; }
        $otherConns = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id <> CONNECTION_ID() AND user <> '\''event_scheduler'\''")->fetchColumn();
        echo "BIND=" . $bind . "|XBIND=" . $xbind . "|REMOTE_COUNT=" . count($remote) . "|OTHER_CONNS=" . $otherConns . "|REMOTE=" . (count($remote) > 0 ? implode(",", $remote) : "NONE");
    } catch (Throwable $e) {
        echo "ERR=1";
        exit(1);
    }
')
echo "EXTERNAL_DB_ACCESS_AUDIT: $EXT_DB_CONTROL"
if [[ "$EXT_DB_CONTROL" != BIND=* ]]; then
    echo "DEPLOYMENT_ABORT: F11 authoritative mysql.user / bind verification failed ($EXT_DB_CONTROL)." >&2
    exit 64
fi
EXT_BIND=$(echo "$EXT_DB_CONTROL" | awk -F'|' '{print $1}' | cut -d'=' -f2)
EXT_XBIND=$(echo "$EXT_DB_CONTROL" | awk -F'|' '{print $2}' | cut -d'=' -f2)
EXT_REMOTE_CNT=$(echo "$EXT_DB_CONTROL" | awk -F'|' '{print $3}' | cut -d'=' -f2)
EXT_OTHER_CONNS=$(echo "$EXT_DB_CONTROL" | awk -F'|' '{print $4}' | cut -d'=' -f2)
if { [ "$EXT_BIND" != "127.0.0.1" ] && [ "$EXT_BIND" != "::1" ] && [ "$EXT_BIND" != "localhost" ]; } \
    || { [ "$EXT_XBIND" != "127.0.0.1" ] && [ "$EXT_XBIND" != "::1" ] && [ "$EXT_XBIND" != "localhost" ] && [ "$EXT_XBIND" != "DISABLED" ]; } \
    || [ "${EXT_REMOTE_CNT:-1}" -ne 0 ] \
    || [ "${EXT_OTHER_CONNS:-1}" -ne 0 ]; then
    echo "DEPLOYMENT_ABORT: F11/F12 full-window external DB writer isolation not enforceable (bind=$EXT_BIND xbind=$EXT_XBIND remote_accounts=${EXT_REMOTE_CNT:-UNKNOWN} other_conns=${EXT_OTHER_CONNS:-UNKNOWN}). Require loopback-only MySQL/X binding, zero remote-host accounts, and zero concurrent connections." >&2
    exit 64
fi

# 4. Enforceable continuous writer-silence window: 0 InnoDB transactions, 0 active non-Sleep queries, AND 0 write-digest drift
WAIT_SECS=0
FREEZE_VERIFIED="false"
while [ "$WAIT_SECS" -lt 15 ]; do
    ACTIVE_TRX=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
        "SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_mysql_thread_id <> CONNECTION_ID();")
    ACTIVE_PROCS=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
        "SELECT COUNT(*) FROM information_schema.processlist WHERE db = '${PROD_DB_NAME}' AND id <> CONNECTION_ID() AND command <> 'Sleep';")
    if [ "$ACTIVE_TRX" -eq 0 ] && [ "$ACTIVE_PROCS" -eq 0 ]; then
        DIGEST_A=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e "
            SELECT CONCAT_WS('|',
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.deals),
                COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.deals),''),
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.transmittals),
                COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.transmittals),''),
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs),
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.failed_jobs)
            );
        ")
        sleep 2
        ACTIVE_TRX2=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
            "SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_mysql_thread_id <> CONNECTION_ID();")
        ACTIVE_PROCS2=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
            "SELECT COUNT(*) FROM information_schema.processlist WHERE db = '${PROD_DB_NAME}' AND id <> CONNECTION_ID() AND command <> 'Sleep';")
        DIGEST_B=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e "
            SELECT CONCAT_WS('|',
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.deals),
                COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.deals),''),
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.transmittals),
                COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.transmittals),''),
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs),
                (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.failed_jobs)
            );
        ")
        if [ "$ACTIVE_TRX2" -eq 0 ] && [ "$ACTIVE_PROCS2" -eq 0 ] && [ "$DIGEST_A" = "$DIGEST_B" ]; then
            FREEZE_VERIFIED="true"
            break
        fi
    fi
    sleep 1
    WAIT_SECS=$((WAIT_SECS + 1))
done
if [ "$FREEZE_VERIFIED" != "true" ]; then
    echo "DEPLOYMENT_ABORT: Complete writer freeze could not be established (active transactions/queries or mutation drift detected)." >&2
    exit 64
fi
echo "WRITER_FREEZE_ENFORCED: HTTP 503 verified, Supervisor workers STOPPED, scheduler/artisan writers drained, 0 InnoDB trx, 0 write drift."

# ------------------------------------------------------------------------------
# 9. FRESH QUIESCED RECOVERY BACKUP + ISOLATED RESTRICTED RESTORATION TEST (F06)
# ------------------------------------------------------------------------------
DEPLOY_STEP="QUIESCED_RECOVERY_BACKUP_AND_TEST"
echo "=== STEP 6: CREATING & EMPIRICALLY TESTING FRESH QUIESCED RECOVERY BACKUP (F06) ==="

rm -f "$QUIESCED_RECOVERY_EVIDENCE"
PRE_LEDGER_SHA=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT CONCAT(id,':',migration,':',batch) FROM \`${PROD_DB_NAME}\`.migrations ORDER BY id;" | sha256sum | awk '{print $1}')
PRE_TABLE_LIST_SHA=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT table_name FROM information_schema.tables WHERE table_schema = '${PROD_DB_NAME}' AND table_type='BASE TABLE' ORDER BY table_name;" | sha256sum | awk '{print $1}')
PRE_VALUE_FP=$(compute_critical_value_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$PROD_DB_USER" "$PROD_DB_PASS" "$PROD_DB_NAME")

QUIESCED_TS=$(date -u +"%Y%m%dT%H%M%SZ")
QUIESCED_BACKUP_PATH="${BACKUP_DIR}/ordo_quiesced_recovery_${QUIESCED_TS}_$$.sql.gz"
MYSQL_PWD="$PROD_DB_PASS" mysqldump --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" \
    --single-transaction --quick --skip-lock-tables \
    --triggers --routines --events --set-gtid-purged=OFF --no-tablespaces \
    "$PROD_DB_NAME" | gzip -c > "$QUIESCED_BACKUP_PATH"
chmod 600 "$QUIESCED_BACKUP_PATH"

if [ ! -s "$QUIESCED_BACKUP_PATH" ] || ! gunzip -t "$QUIESCED_BACKUP_PATH"; then
    echo "DEPLOYMENT_ABORT: Quiesced backup missing or gzip integrity check failed!" >&2
    exit 68
fi
QUIESCED_BACKUP_SHA=$(sha256sum "$QUIESCED_BACKUP_PATH" | awk '{print $1}')
sha256sum "$QUIESCED_BACKUP_PATH" > "${QUIESCED_BACKUP_PATH}.sha256"
chmod 600 "${QUIESCED_BACKUP_PATH}.sha256"

# Audit quiesced archive SQL safety before test restore
Q_SQL_AUDIT=$(BACKUP_PATH="$QUIESCED_BACKUP_PATH" SRC_DB="$PROD_DB_NAME" php -r '
    $gz = gzopen(getenv("BACKUP_PATH"), "rb");
    if (!$gz) exit(2);
    $srcDb = preg_quote(getenv("SRC_DB"), "/");
    $c = ["events" => 0, "definers" => 0, "cross" => 0];
    while (!gzeof($gz)) {
        $line = gzgets($gz, 65536);
        if ($line === false) break;
        if (preg_match("/\bCREATE\s+(?:\/\*!\d+\s+)?(?:DEFINER\s*=\s*\S+\s+)?EVENT\b/i", $line)) $c["events"]++;
        if (preg_match("/\bDEFINER\s*=/i", $line)) $c["definers"]++;
        if (preg_match("/(?:^|\s)(?:USE\s+`?" . $srcDb . "`?|CREATE\s+DATABASE\s+[^;]*`?" . $srcDb . "`?|`?" . $srcDb . "`?\.[`a-zA-Z0-9_]+)/i", $line)) {
            if (!preg_match("/^--\s/", ltrim($line))) $c["cross"]++;
        }
    }
    gzclose($gz);
    echo sprintf("EVENTS=%d|DEFINERS=%d|CROSS=%d", $c["events"], $c["definers"], $c["cross"]);
')
if [ "$Q_SQL_AUDIT" != "EVENTS=0|DEFINERS=0|CROSS=0" ]; then
    echo "DEPLOYMENT_ABORT: Quiesced recovery backup failed SQL safety audit ($Q_SQL_AUDIT)!" >&2
    exit 68
fi

# Empirically test-restore the EXACT quiesced backup using a wildcard-free disposable schema & restricted user
R_HEX=$(openssl rand -hex 4 2>/dev/null || printf '%08x' "$((RANDOM * RANDOM))")
R_TS=$(date -u +"%Y%m%d%H%M%S")
RECOV_VERIFY_DB="ordorecov${R_TS}${R_HEX}"
RECOV_VERIFY_USER="ordorec${R_HEX}"
RECOV_VERIFY_PASS=$(openssl rand -hex 20 2>/dev/null || printf '%s%s' "$(date +%s%N)" "$$" | sha256sum | head -c 32)
if [ "$PROD_DB_HOST" = "127.0.0.1" ] || [ "$PROD_DB_HOST" = "localhost" ]; then
    RECOV_HOST_GRANT="$PROD_DB_HOST"
else
    RECOV_HOST_GRANT="%"
fi
if [[ ! "$RECOV_VERIFY_DB" =~ ^[a-zA-Z0-9]+$ ]]; then
    echo "DEPLOYMENT_ABORT: Invalid recovery verification schema name '$RECOV_VERIFY_DB'." >&2
    exit 68
fi

MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -e "
    CREATE DATABASE \`${RECOV_VERIFY_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE USER '${RECOV_VERIFY_USER}'@'${RECOV_HOST_GRANT}' IDENTIFIED BY '${RECOV_VERIFY_PASS}';
    GRANT ALL PRIVILEGES ON \`${RECOV_VERIFY_DB}\`.* TO '${RECOV_VERIFY_USER}'@'${RECOV_HOST_GRANT}';
    FLUSH PRIVILEGES;
"
if MYSQL_PWD="$RECOV_VERIFY_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$RECOV_VERIFY_USER" -e "USE \`${PROD_DB_NAME}\`;" >/dev/null 2>&1; then
    echo "DEPLOYMENT_ABORT: Restricted recovery verification user can access production DB!" >&2
    exit 68
fi
gunzip -c "$QUIESCED_BACKUP_PATH" | MYSQL_PWD="$RECOV_VERIFY_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$RECOV_VERIFY_USER" "$RECOV_VERIFY_DB"

REC_TABLE_LIST_SHA=$(MYSQL_PWD="$RECOV_VERIFY_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$RECOV_VERIFY_USER" "$RECOV_VERIFY_DB" -N -e \
    "SELECT table_name FROM information_schema.tables WHERE table_schema = '${RECOV_VERIFY_DB}' AND table_type='BASE TABLE' ORDER BY table_name;" | sha256sum | awk '{print $1}')
REC_LEDGER_SHA=$(MYSQL_PWD="$RECOV_VERIFY_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$RECOV_VERIFY_USER" "$RECOV_VERIFY_DB" -N -e \
    "SELECT CONCAT(id,':',migration,':',batch) FROM migrations ORDER BY id;" | sha256sum | awk '{print $1}')
REC_VALUE_FP=$(compute_critical_value_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$RECOV_VERIFY_USER" "$RECOV_VERIFY_PASS" "$RECOV_VERIFY_DB")
cleanup_recovery_verify_resources

if [ "$REC_TABLE_LIST_SHA" != "$PRE_TABLE_LIST_SHA" ] || [ "$REC_LEDGER_SHA" != "$PRE_LEDGER_SHA" ] || [ "$REC_VALUE_FP" != "$PRE_VALUE_FP" ]; then
    echo "DEPLOYMENT_ABORT: Quiesced recovery backup test-restore parity mismatch! Refusing to migrate." >&2
    exit 68
fi

# Write bound recovery evidence file (F06)
cat << EOF > "$QUIESCED_RECOVERY_EVIDENCE"
QUIESCED_RESTORE_VERIFIED="true"
QUIESCED_BACKUP_PATH="${QUIESCED_BACKUP_PATH}"
QUIESCED_BACKUP_SHA="${QUIESCED_BACKUP_SHA}"
SOURCE_DATABASE="${PROD_DB_NAME}"
PRE_MIGRATION_LEDGER_SHA="${PRE_LEDGER_SHA}"
PRE_MIGRATION_TABLE_LIST_SHA="${PRE_TABLE_LIST_SHA}"
PRE_MIGRATION_VALUE_FINGERPRINT="${PRE_VALUE_FP}"
CANDIDATE_SHA="${TARGET_SHA}"
CANDIDATE_TREE="${TARGET_TREE}"
PREVIOUS_RELEASE_ID="${EXPECTED_PREV_RELEASE}"
PREVIOUS_RELEASE_SHA="${EXPECTED_PREV_SHA}"
VERIFIED_AT="${QUIESCED_TS}"
EOF
chmod 600 "$QUIESCED_RECOVERY_EVIDENCE"
echo "QUIESCED_RECOVERY_VERIFIED: $QUIESCED_BACKUP_PATH (SHA-256: $QUIESCED_BACKUP_SHA | Evidence: $QUIESCED_RECOVERY_EVIDENCE)"

# ------------------------------------------------------------------------------
# 10. RECHECK EXACT LIVE LEDGER AFTER QUIESCE & EXECUTE EXPLICIT 18-MIGRATION ALLOWLIST
# ------------------------------------------------------------------------------
DEPLOY_STEP="POST_QUIESCE_LEDGER_RECHECK_AND_MIGRATE"
echo "=== STEP 7: RECHECKING LIVE LEDGER & EXECUTING EXPLICIT 18-MIGRATION ALLOWLIST ==="

PRE_MIG_AUDIT=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*), COALESCE(MAX(batch),0) FROM \`${PROD_DB_NAME}\`.migrations;")
PRE_MIG_COUNT=$(echo "$PRE_MIG_AUDIT" | awk '{print $1}')
PRE_MIG_BATCH=$(echo "$PRE_MIG_AUDIT" | awk '{print $2}')

if [ "$PRE_MIG_COUNT" -ne "$EXPECTED_BASELINE_MIGRATIONS" ] || [ "$PRE_MIG_BATCH" -ne "$EXPECTED_BASELINE_BATCH" ]; then
    echo "DEPLOYMENT_ABORT: Post-quiesce ledger drift detected (count=$PRE_MIG_COUNT batch=$PRE_MIG_BATCH)." >&2
    exit 69
fi

cd "$NEW_RELEASE_DIR"
LIVE_PENDING_JSON=$(php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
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
if [ "$LIVE_PENDING_JSON" != "$EXPECTED_FULL_PENDING" ]; then
    echo "DEPLOYMENT_ABORT: Post-quiesce full pending migration set mismatch!" >&2
    echo "Actual:   $LIVE_PENDING_JSON" >&2
    echo "Expected: $EXPECTED_FULL_PENDING" >&2
    exit 70
fi
echo "POST_QUIESCE_LEDGER_CONFIRMED: Exactly 509 ran (batch 137) + 18 approved Deals + 1 deferred Messenger pending."

# Enforce mandatory tested recovery evidence gate right BEFORE live schema mutation (F06)
if [ ! -f "$QUIESCED_RECOVERY_EVIDENCE" ]; then
    echo "DEPLOYMENT_ABORT: Mandatory quiesced recovery evidence missing at $QUIESCED_RECOVERY_EVIDENCE!" >&2
    exit 68
fi
# shellcheck disable=SC1090
source "$QUIESCED_RECOVERY_EVIDENCE"
if [ "${QUIESCED_RESTORE_VERIFIED:-}" != "true" ] \
    || [ "${SOURCE_DATABASE:-}" != "$PROD_DB_NAME" ] \
    || [ "${CANDIDATE_SHA:-}" != "$TARGET_SHA" ] \
    || [ "${PREVIOUS_RELEASE_ID:-}" != "$EXPECTED_PREV_RELEASE" ] \
    || [ "${PREVIOUS_RELEASE_SHA:-}" != "$EXPECTED_PREV_SHA" ] \
    || [ "$(sha256sum "${QUIESCED_BACKUP_PATH:-/nonexistent}" 2>/dev/null | awk '{print $1}')" != "${QUIESCED_BACKUP_SHA:-INVALID}" ]; then
    echo "DEPLOYMENT_ABORT: Bound quiesced recovery evidence validation failed prior to migration!" >&2
    exit 68
fi
echo "RECOVERY_EVIDENCE_GATE_PASS: Tested quiesced backup bound to DB/ledger/candidate/baseline verified."

# Full-window writer-isolation pre-migration sentinel (Step 15.34.10)
SYSTEM_CRON_PATHS=(/etc/crontab /etc/cron.d /etc/cron.hourly /etc/cron.daily /etc/cron.weekly /etc/cron.monthly /var/spool/cron/crontabs)
SYSTEM_CRON_HITS=""
for cron_path in "${SYSTEM_CRON_PATHS[@]}"; do
    [ -e "$cron_path" ] || continue
    if [ ! -r "$cron_path" ]; then
        echo "DEPLOYMENT_ABORT: Cannot read system cron path $cron_path; scheduled writer isolation is unknown." >&2
        exit 64
    fi
    if [ -d "$cron_path" ]; then
        hits=$(find "$cron_path" -maxdepth 1 -type f -readable -print0 2>/dev/null | xargs -0 -r grep -nHEi 'artisan[[:space:]]+(queue:(work|listen)|schedule:(run|work)|horizon|[^[:space:]]+:[^[:space:]]+)' 2>/dev/null || true)
    else
        hits=$(grep -nHEi 'artisan[[:space:]]+(queue:(work|listen)|schedule:(run|work)|horizon|[^[:space:]]+:[^[:space:]]+)' "$cron_path" 2>/dev/null || true)
    fi
    if [ -n "$hits" ]; then SYSTEM_CRON_HITS="${SYSTEM_CRON_HITS}${cron_path}: ${hits}\n"; fi
done
if [ -n "$SYSTEM_CRON_HITS" ]; then
    echo "DEPLOYMENT_ABORT: System cron contains a potential Laravel scheduled writer; suspend it through its owning service before migration." >&2
    printf '%b' "$SYSTEM_CRON_HITS" >&2
    exit 64
fi
ACTIVE_CRON_PRE=$( { crontab -l 2>/dev/null || true; } | { grep -Ev '^\s*#' || true; } | { grep -cE "(${SITE_DIR}|ordo\.jknc\.io).*artisan[[:space:]]+queue:(work|listen)" || true; } )
if [ "${ACTIVE_CRON_PRE:-0}" -ne 0 ] || pgrep -f "$WRITER_PATTERN" >/dev/null 2>&1; then
    echo "DEPLOYMENT_ABORT: Queue/cron writer detected immediately prior to migration execution!" >&2
    exit 64
fi
PRE_WINDOW_SENTINEL=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e "
    SELECT CONCAT_WS('|',
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs WHERE reserved_at IS NOT NULL),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.failed_jobs),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.users),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.users),''),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.deals),
        COALESCE((SELECT SUM(id) FROM \`${PROD_DB_NAME}\`.deals),0),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.services),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.services),''),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.products),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.products),''),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.transmittals),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.transmittals),'')
    );
")

# Mark schema mutation active BEFORE executing explicit allowlist migrations
SCHEMA_MUTATION_STARTED="true"
php artisan migrate --force "${MIGRATION_PATHS_ARGS[@]}"

# Verify exact post-migration ledger, dynamic batch, deferred Messenger still pending, and canonical schema fingerprint (F04)
EXPECTED_FINAL_COUNT=$((PRE_MIG_COUNT + 18))
EXPECTED_NEW_BATCH=$((PRE_MIG_BATCH + 1))

POST_MIG_AUDIT=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*), COALESCE(MAX(batch),0) FROM \`${PROD_DB_NAME}\`.migrations;")
FINAL_COUNT=$(echo "$POST_MIG_AUDIT" | awk '{print $1}')
FINAL_BATCH=$(echo "$POST_MIG_AUDIT" | awk '{print $2}')

if [ "$FINAL_COUNT" -ne "$EXPECTED_FINAL_COUNT" ] || [ "$FINAL_BATCH" -ne "$EXPECTED_NEW_BATCH" ]; then
    echo "DEPLOYMENT_ABORT: Post-migration ledger mismatch (count=$FINAL_COUNT expected=$EXPECTED_FINAL_COUNT, batch=$FINAL_BATCH expected=$EXPECTED_NEW_BATCH)." >&2
    exit 65
fi

NEW_BATCH_ROWS=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT migration FROM \`${PROD_DB_NAME}\`.migrations WHERE batch = ${FINAL_BATCH} ORDER BY migration;")
EXPECTED_BATCH_SORTED=$(printf '%s\n' "${APPROVED_NAMES[@]}" | sort)
if [ "$NEW_BATCH_ROWS" != "$EXPECTED_BATCH_SORTED" ]; then
    echo "DEPLOYMENT_ABORT: Executed batch ${FINAL_BATCH} entries do not match exact 18 Deals allowlist!" >&2
    exit 66
fi

DEF_IN_LEDGER=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.migrations WHERE migration = '${DEFERRED_MESSENGER_MIGRATION}';")
DEF_TABLES_EXIST=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${PROD_DB_NAME}' AND table_name IN ('messaging_webhook_events','messaging_provider_peers','messaging_provider_receipts');")
if [ "$DEF_IN_LEDGER" -ne 0 ] || [ "$DEF_TABLES_EXIST" -ne 0 ]; then
    echo "DEPLOYMENT_ABORT: Deferred Messenger migration unexpectedly modified live DB!" >&2
    exit 66
fi

LIVE_SCHEMA_FP=$(compute_canonical_schema_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$PROD_DB_USER" "$PROD_DB_PASS" "$PROD_DB_NAME")
if [ "$LIVE_SCHEMA_FP" != "$REH_SCHEMA_FP" ]; then
    echo "DEPLOYMENT_ABORT: Live canonical schema fingerprint ($LIVE_SCHEMA_FP) != rehearsed fingerprint ($REH_SCHEMA_FP)!" >&2
    exit 67
fi

# Full-window post-migration writer-isolation & critical value integrity verification (BEFORE symlink activation!)
POST_VALUE_FP=$(compute_critical_value_fingerprint "$PROD_DB_HOST" "$PROD_DB_PORT" "$PROD_DB_USER" "$PROD_DB_PASS" "$PROD_DB_NAME")
POST_WINDOW_SENTINEL=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e "
    SELECT CONCAT_WS('|',
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.jobs WHERE reserved_at IS NOT NULL),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.failed_jobs),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.users),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.users),''),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.deals),
        COALESCE((SELECT SUM(id) FROM \`${PROD_DB_NAME}\`.deals),0),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.services),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.services),''),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.products),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.products),''),
        (SELECT COUNT(*) FROM \`${PROD_DB_NAME}\`.transmittals),
        COALESCE((SELECT MAX(updated_at) FROM \`${PROD_DB_NAME}\`.transmittals),'')
    );
")
POST_MIG_TRX=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_mysql_thread_id <> CONNECTION_ID();")
POST_MIG_PROCS=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" -N -e \
    "SELECT COUNT(*) FROM information_schema.processlist WHERE db = '${PROD_DB_NAME}' AND id <> CONNECTION_ID() AND command <> 'Sleep';")
if [ "$POST_VALUE_FP" != "$PRE_VALUE_FP" ] || [ "$POST_WINDOW_SENTINEL" != "$PRE_WINDOW_SENTINEL" ] || [ "${POST_MIG_TRX:-1}" -ne 0 ] || [ "${POST_MIG_PROCS:-1}" -ne 0 ] || pgrep -f "$WRITER_PATTERN" >/dev/null 2>&1; then
    echo "DEPLOYMENT_ABORT: Full-window writer isolation breach detected during migration window! Refusing symlink activation." >&2
    exit 67
fi
echo "FULL_WINDOW_ISOLATION_VERIFIED: Zero concurrent writes or worker spawns across entire migration window; critical values 100% preserved."
echo "LIVE_MIGRATIONS_VERIFIED: Count=$FINAL_COUNT ActualBatch=$FINAL_BATCH DeferredMessenger=PENDING CanonicalSchemaFP=$LIVE_SCHEMA_FP"

# ------------------------------------------------------------------------------
# 11. COMPILE CANDIDATE CACHES & ATOMIC SYMLINK SWITCHOVER
# ------------------------------------------------------------------------------
DEPLOY_STEP="COMPILE_CACHES_AND_ACTIVATE"
echo "=== STEP 8: COMPILING CACHES & EXECUTING ATOMIC SYMLINK SWITCHOVER ==="

cd "$NEW_RELEASE_DIR"
php artisan config:cache
php artisan route:cache
php artisan view:cache

ln -sfn "$NEW_RELEASE_DIR" "${SITE_DIR}/current_tmp"
mv -Tf "${SITE_DIR}/current_tmp" "${SITE_DIR}/current"
SYMLINK_ACTIVATED="true"

# Reload PHP-FPM using EXPLICITLY AUTHORIZED Forge service command (fail-closed)
echo "Reloading PHP-FPM via authorized command: sudo -n /usr/sbin/service php8.5-fpm reload"
if ! sudo -n /usr/sbin/service php8.5-fpm reload; then
    echo "DEPLOYMENT_ABORT: Authorized PHP-FPM reload command failed!" >&2
    exit 75
fi

# Restore ONLY previously RUNNING Supervisor workers (fail-closed on failure)
restore_previously_running_workers strict || exit 76

# Exit maintenance mode ONLY if this deployment entered it
if [ "$PREEXISTING_MAINTENANCE" = "false" ]; then
    cd "${SITE_DIR}/current"
    php artisan up
    MAINTENANCE_ENTERED_BY_US="false"
    echo "APPLICATION_ONLINE: Live release activated at $(date -u +"%Y-%m-%dT%H:%M:%SZ")"
else
    echo "MAINTENANCE_PRESERVED: Pre-existing maintenance mode preserved as before deployment."
fi

# ------------------------------------------------------------------------------
# 12. POST-DEPLOYMENT HEALTH & ROLE-APPROPRIATE AUTH SMOKE TESTS (ZERO PII LOGS)
# ------------------------------------------------------------------------------
DEPLOY_STEP="POST_DEPLOYMENT_HEALTHCHECK"
echo "=== STEP 9: POST-DEPLOYMENT HEALTH & ROLE-APPROPRIATE SMOKE VERIFICATION ==="
sleep 2

if [ "$PREEXISTING_MAINTENANCE" = "false" ]; then
    HTTP_CODE=$(curl -fsSIL --max-time 15 -o /dev/null -w "%{http_code}" "https://ordo.jknc.io" || echo "FAIL")
    if [ "$HTTP_CODE" != "200" ]; then
        echo "DEPLOYMENT_ABORT: https://ordo.jknc.io resolved to HTTP $HTTP_CODE (expected 200)." >&2
        exit 71
    fi
    LOGIN_HTTP=$(curl -fsSI --max-time 10 -o /dev/null -w "%{http_code}" "https://ordo.jknc.io/login" || echo "FAIL")
    if [ "$LOGIN_HTTP" != "200" ]; then
        echo "DEPLOYMENT_ABORT: /login returned HTTP $LOGIN_HTTP (expected 200)." >&2
        exit 72
    fi
    echo "PUBLIC_HEALTHCHECK_PASS: https://ordo.jknc.io -> HTTP 200 | /login -> HTTP 200"
fi

cd "${SITE_DIR}/current"
AUTH_VERIFY_RESULT=$(php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $kernel = $app->make("Illuminate\Contracts\Http\Kernel");
    $kernel->bootstrap();
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Auth;
    use Illuminate\Support\Facades\DB;

    $user = \App\Models\User::query()
        ->whereIn(DB::raw("LOWER(role)"), ["superadmin", "admin"])
        ->orderBy("id")
        ->first();
    if (!$user) {
        echo "NO_ADMIN_USER";
        exit(1);
    }

    $reqDeals = Request::create("/deals", "GET");
    $app->instance("request", $reqDeals);
    Auth::guard("web")->setUser($user);
    $resDeals = $kernel->handle($reqDeals);
    $dealsStatus = $resDeals->getStatusCode();
    $kernel->terminate($reqDeals, $resDeals);

    $reqCreate = Request::create("/deals/create", "GET");
    $app->instance("request", $reqCreate);
    Auth::guard("web")->setUser($user);
    $resCreate = $kernel->handle($reqCreate);
    $createStatus = $resCreate->getStatusCode();
    $kernel->terminate($reqCreate, $resCreate);

    $transV2Enabled = (bool) config("transmittal_v2.enabled", false);
    $reqTrans = Request::create("/transmittal", "GET");
    $app->instance("request", $reqTrans);
    Auth::guard("web")->setUser($user);
    $resTrans = $kernel->handle($reqTrans);
    $transStatus = $resTrans->getStatusCode();
    $kernel->terminate($reqTrans, $resTrans);

    $roleLabel = strtolower((string) $user->role);
    echo "ROLE={$roleLabel}|DEALS_STATUS={$dealsStatus}|DEALS_CREATE_STATUS={$createStatus}|TRANSMITTAL_V2_ENABLED=" . ($transV2Enabled ? "true" : "false") . "|TRANSMITTAL_STATUS={$transStatus}";
' 2>/dev/null || echo "FAIL")

echo "AUTH_SMOKE_AUDIT (ZERO_PII): $AUTH_VERIFY_RESULT"
DEALS_ST=$(echo "$AUTH_VERIFY_RESULT" | grep -o 'DEALS_STATUS=[0-9]*' | cut -d'=' -f2 || echo "FAIL")
CREATE_ST=$(echo "$AUTH_VERIFY_RESULT" | grep -o 'DEALS_CREATE_STATUS=[0-9]*' | cut -d'=' -f2 || echo "FAIL")
TV2_FLAG=$(echo "$AUTH_VERIFY_RESULT" | grep -o 'TRANSMITTAL_V2_ENABLED=[a-z]*' | cut -d'=' -f2 || echo "false")
TRANS_ST=$(echo "$AUTH_VERIFY_RESULT" | grep -o 'TRANSMITTAL_STATUS=[0-9]*' | cut -d'=' -f2 || echo "FAIL")

if [ "$DEALS_ST" != "200" ] || [ "$CREATE_ST" != "200" ]; then
    echo "DEPLOYMENT_ABORT: Deals smoke check failed (/deals=$DEALS_ST, /deals/create=$CREATE_ST)." >&2
    exit 73
fi
if [ "$TV2_FLAG" = "true" ] && [ "$TRANS_ST" != "200" ]; then
    echo "DEPLOYMENT_ABORT: Transmittal V2 smoke check failed (/transmittal=$TRANS_ST)." >&2
    exit 74
fi

SMOKE_COUNTS=$(MYSQL_PWD="$PROD_DB_PASS" mysql --host="$PROD_DB_HOST" --port="$PROD_DB_PORT" --user="$PROD_DB_USER" "$PROD_DB_NAME" -N -e "
    SELECT CONCAT(
        'deals=', (SELECT COUNT(*) FROM deals),
        '|proposals=', (SELECT COUNT(*) FROM proposals),
        '|deal_finance_documents=', (SELECT COUNT(*) FROM deal_finance_documents),
        '|deal_payment_allocations=', (SELECT COUNT(*) FROM deal_payment_allocations),
        '|transmittals=', (SELECT COUNT(*) FROM transmittals),
        '|services=', (SELECT COUNT(*) FROM services),
        '|products=', (SELECT COUNT(*) FROM products)
    );
")
echo "FUNCTIONAL_COUNTS_VERIFIED: $SMOKE_COUNTS"

# Restore exact preserved original crontab ONLY after all post-deployment healthchecks PASS (Step 15.34.6)
DEPLOY_STEP="RESTORE_ORIGINAL_CRONTAB"
restore_suspended_crontab strict || exit 77

echo "======================================================================"
echo "ORDO DEALS V2.0.0 ATOMIC PRODUCTION DEPLOYMENT SUCCESSFUL (STEP 15.34.10)"
echo "Active Release:     $NEW_RELEASE_DIR"
echo "Committed SHA:      $TARGET_SHA"
echo "Migration Total:    $FINAL_COUNT (Actual Batch $FINAL_BATCH)"
echo "Deferred Messenger: PENDING (untouched)"
echo "Schema Fingerprint: $LIVE_SCHEMA_FP"
echo "Quiesced Backup:    $QUIESCED_BACKUP_PATH"
echo "======================================================================"
exit 0
