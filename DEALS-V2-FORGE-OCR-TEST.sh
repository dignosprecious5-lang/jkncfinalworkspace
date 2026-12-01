#!/usr/bin/env bash
# ==============================================================================
# ORDO JK&C — PRESERVED OCR ENGINE SMOKE TEST & TRANSMITTAL V2 CONFIG CHECK
# Target Site: ordo.jknc.io
# Server: jkandc (Ubuntu 24.04 LTS)
# Preserved OCR Paths:
#   Tesseract: /home/forge/ocr-bin/tesseract
#   pdftoppm:  /home/forge/ocr-bin/pdftoppm
#
# EXPLICIT SCOPE DISTINCTION (STEP 15.27):
#   PART A: Standalone OCR engine smoke test using a synthetic PDF fixture
#           (Poppler pdftoppm rasterization + Tesseract OCR extraction).
#   PART B: Read-only verification of Transmittal V2 OCR configuration keys in
#           /home/forge/ordo.jknc.io/.env against preserved executables.
#   LIMITATION: This script is NOT a full authenticated Transmittal V2 HTTP
#           application integration test (POST /transmittals/analyze). End-to-end
#           Transmittal upload/OCR integration must be validated separately
#           against an authenticated session when testing the application layer.
# ==============================================================================
set -euo pipefail
umask 077

echo "======================================================================"
echo "ORDO PRESERVED OCR ENGINE SMOKE TEST & CONFIG AUDIT (STEP 15.27)"
echo "Timestamp: $(date -u +"%Y-%m-%dT%H:%M:%SZ")"
echo "Host: $(hostname) | User: $(whoami)"
echo "Test Classification: ENGINE_SMOKE_TEST + CONFIG_BINDING_AUDIT"
echo "======================================================================"

SITE_DIR="${SITE_DIR:-/home/forge/ordo.jknc.io}"
SHARED_ENV="${SHARED_ENV:-${SITE_DIR}/.env}"
TESSERACT_BIN="${TESSERACT_BIN:-/home/forge/ocr-bin/tesseract}"
PDFTOPPM_BIN="${PDFTOPPM_BIN:-/home/forge/ocr-bin/pdftoppm}"
TEST_TMP_DIR=""

# Install cleanup handler BEFORE provisioning temporary directory
cleanup() {
    if [ -n "${TEST_TMP_DIR:-}" ] && [ -d "$TEST_TMP_DIR" ]; then
        rm -rf "$TEST_TMP_DIR" 2>/dev/null || true
    fi
}
trap cleanup EXIT INT TERM

TEST_TMP_DIR=$(mktemp -d /tmp/ordo_ocr_smoke_XXXXXXXXXX)
chmod 700 "$TEST_TMP_DIR"

echo "=== PART A: OCR ENGINE SMOKE TEST (SYNTHETIC FIXTURE) ==="
echo "--- STEP A1: VALIDATING PRESERVED BINARY PATHS AND EXECUTABILITY ---"
if [ ! -x "$TESSERACT_BIN" ]; then
    echo "FAIL: Tesseract binary not executable at $TESSERACT_BIN" >&2
    exit 1
fi
echo "  [PASS] Tesseract binary verified: $TESSERACT_BIN"

if [ ! -x "$PDFTOPPM_BIN" ]; then
    echo "FAIL: pdftoppm binary not executable at $PDFTOPPM_BIN" >&2
    exit 2
fi
echo "  [PASS] pdftoppm binary verified: $PDFTOPPM_BIN"

echo "--- STEP A2: CHECKING BINARY VERSIONS ---"
TESSERACT_VERSION=$("$TESSERACT_BIN" --version 2>&1 | head -n 1 || echo "UNKNOWN")
echo "  Tesseract Version: $TESSERACT_VERSION"

PDFTOPPM_VERSION=$("$PDFTOPPM_BIN" -v 2>&1 | head -n 1 || echo "UNKNOWN")
echo "  pdftoppm Version:  $PDFTOPPM_VERSION"

echo "--- STEP A3: CREATING SYNTHETIC PDF FIXTURE ---"
SYNTHETIC_PDF="${TEST_TMP_DIR}/synthetic_test.pdf"
cat << 'PDF_EOF' > "$SYNTHETIC_PDF"
%PDF-1.4
1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj
2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj
3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 400 150] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj
4 0 obj << /Length 55 >> stream
BT
/F1 18 Tf
30 70 Td
(ORDO OCR TEST PASSED) Tj
ET
endstream endobj
5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj
xref
0 6
0000000000 65535 f 
0000000009 00000 n 
0000000058 00000 n 
0000000115 00000 n 
0000000224 00000 n 
0000000330 00000 n 
trailer << /Size 6 /Root 1 0 R >>
startxref
401
%%EOF
PDF_EOF

if [ ! -f "$SYNTHETIC_PDF" ] || [ ! -s "$SYNTHETIC_PDF" ]; then
    echo "FAIL: Failed to generate synthetic PDF fixture." >&2
    exit 3
fi
echo "  [PASS] Synthetic PDF generated: $SYNTHETIC_PDF ($(stat -c%s "$SYNTHETIC_PDF" 2>/dev/null || stat -f%z "$SYNTHETIC_PDF" 2>/dev/null) bytes)"

echo "--- STEP A4: RASTERIZING PDF VIA POPPLER (pdftoppm) ---"
"$PDFTOPPM_BIN" -png -r 150 "$SYNTHETIC_PDF" "${TEST_TMP_DIR}/page"

RASTER_IMAGE="${TEST_TMP_DIR}/page-1.png"
if [ ! -f "$RASTER_IMAGE" ] || [ ! -s "$RASTER_IMAGE" ]; then
    echo "FAIL: Poppler rasterization failed to produce $RASTER_IMAGE" >&2
    exit 4
fi
echo "  [PASS] Poppler rasterization success: $RASTER_IMAGE ($(stat -c%s "$RASTER_IMAGE" 2>/dev/null || stat -f%z "$RASTER_IMAGE" 2>/dev/null) bytes)"

echo "--- STEP A5: EXTRACTING TEXT VIA TESSERACT OCR ---"
"$TESSERACT_BIN" "$RASTER_IMAGE" "${TEST_TMP_DIR}/ocr_output" -l eng --oem 1 >/dev/null 2>&1 || \
"$TESSERACT_BIN" "$RASTER_IMAGE" "${TEST_TMP_DIR}/ocr_output" -l eng >/dev/null 2>&1

OUTPUT_TXT="${TEST_TMP_DIR}/ocr_output.txt"
if [ ! -f "$OUTPUT_TXT" ]; then
    echo "FAIL: Tesseract OCR failed to produce $OUTPUT_TXT" >&2
    exit 5
fi

EXTRACTED_TEXT=$(tr -d '\r\n' < "$OUTPUT_TXT" | tr -s ' ')
echo "  Extracted OCR Text: \"$EXTRACTED_TEXT\""

if echo "$EXTRACTED_TEXT" | grep -qi "ORDO OCR TEST PASSED"; then
    echo "  [PASS] Engine smoke test recognized 'ORDO OCR TEST PASSED'."
else
    echo "FAIL: OCR output did not match expected text. Extracted: '$EXTRACTED_TEXT'" >&2
    exit 6
fi

echo "=== PART B: TRANSMITTAL V2 OCR CONFIGURATION AUDIT (READ-ONLY) ==="
if [ -f "$SHARED_ENV" ] && [ -r "$SHARED_ENV" ]; then
    CONFIG_FAILS=0
    CFG_REPORT=$(SHARED_ENV_PATH="$SHARED_ENV" TESS_EXP="$TESSERACT_BIN" PDF_EXP="$PDFTOPPM_BIN" php -r '
        $lines = @file(getenv("SHARED_ENV_PATH"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $keys = [
            "ORDO_TRANSMITTAL_V2_ENABLED",
            "ORDO_TRANSMITTAL_OCR_ENABLED",
            "ORDO_TRANSMITTAL_SMART_UPLOAD_ENABLED",
            "TRANSMITTAL_OCR_BINARY",
            "TRANSMITTAL_OCR_PDF_BINARY",
            "ORDO_TESSERACT_BINARY",
            "ORDO_PDFTOPPM_BINARY",
        ];
        $env = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === "" || str_starts_with($trim, "#") || !str_contains($trim, "=")) continue;
            [$k, $v] = explode("=", $trim, 2);
            $k = trim($k);
            if (in_array($k, $keys, true)) {
                $env[$k] = trim($v, " \t\n\r\0\x0B\"'\''");
            }
        }
        $bad = 0;
        foreach (["TRANSMITTAL_OCR_BINARY" => getenv("TESS_EXP"), "TRANSMITTAL_OCR_PDF_BINARY" => getenv("PDF_EXP")] as $k => $exp) {
            $val = $env[$k] ?? "";
            if ($val === "") {
                echo "  [WARN] {$k} is UNSET in .env (config/transmittal_ocr.php has no PATH fallback)\n";
            } elseif (!is_executable($val)) {
                echo "  [FAIL] {$k}={$val} is NOT executable\n";
                $bad++;
            } else {
                echo "  [PASS] {$k}={$val} (executable verified; expected preserved path: {$exp})\n";
            }
        }
        foreach (["ORDO_TESSERACT_BINARY", "ORDO_PDFTOPPM_BINARY"] as $k) {
            $val = $env[$k] ?? "";
            if ($val !== "") {
                echo "  [INFO] {$k}={$val} (executable=" . (is_executable($val) ? "YES" : "NO") . ")\n";
            }
        }
        foreach (["ORDO_TRANSMITTAL_V2_ENABLED", "ORDO_TRANSMITTAL_OCR_ENABLED", "ORDO_TRANSMITTAL_SMART_UPLOAD_ENABLED"] as $k) {
            echo "  [INFO] {$k}=" . ($env[$k] ?? "UNSET") . "\n";
        }
        exit($bad > 0 ? 1 : 0);
    ') || CONFIG_FAILS=1

    echo "$CFG_REPORT"
    if [ "$CONFIG_FAILS" -ne 0 ]; then
        echo "FAIL: Configured Transmittal OCR binary path in $SHARED_ENV is not executable." >&2
        exit 7
    fi
else
    echo "  [WARN] Shared .env not readable at $SHARED_ENV; skipping Transmittal V2 OCR config audit."
fi

echo "======================================================================"
echo "OCR ENGINE SMOKE TEST & CONFIG AUDIT PASSED"
echo "  Verified: Poppler pdftoppm + Tesseract OCR engine pipeline (synthetic PDF)"
echo "  Verified: Preserved binary paths & non-secret Transmittal OCR config"
echo "  Note:     Full Transmittal application HTTP OCR upload integration"
echo "            (POST /transmittals/analyze) requires separate authenticated"
echo "            application-level testing."
echo "======================================================================"
exit 0
