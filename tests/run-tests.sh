#!/bin/bash
# Comprehensive test runner for noiiolelo test suite
# Generates JSON reports and detailed console output
# Based on retree-hawaii test runner pattern

set -euo pipefail

SERVER_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TEST_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

TIMESTAMP=$(date +"%Y%m%d-%H%M%S")
REPORT_DIR="$SERVER_DIR/tests/reports"
REPORTS_DIR="$REPORT_DIR"
TEXT_REPORT="$REPORT_DIR/test-report-$TIMESTAMP.txt"
XML_REPORT="$REPORT_DIR/junit-$TIMESTAMP.xml"
JSON_REPORT="$REPORT_DIR/test-report-$TIMESTAMP.json"
SKIP_LOG="$REPORT_DIR/skip-messages-$TIMESTAMP.jsonl"
# Skip-message sidecar: PHPUnit's JUnit output omits skip messages, so the
# SkipLogExtension records them at runtime and junit_to_json.py merges them.
export NOIIOLELO_SKIP_LOG="$SKIP_LOG"
VIEW_DIR="https://noiiolelo.worldspot.org/tests/"
PHPUNIT=$SERVER_DIR/vendor/bin/phpunit
HEARTBEAT_SECONDS=20
ACTIVE_CMD_PID=""
ACTIVE_HEARTBEAT_PID=""
CLEANUP_DAYS=""
# Fast mode is the default: skip the two suites whose tests do live scraping
# and full-table scans, and narrow data providers to MySQL. --full restores
# the complete run.
FAST=1
PHPUNIT_FAST_ARGS=()

cd $SERVER_DIR

# Create reports directory if it doesn't exist
mkdir -p "$REPORT_DIR"

timestamp() {
    date '+%H:%M:%S'
}

verbose_log() {
    if [ "${VERBOSE:-0}" = "1" ]; then
        echo "[$(timestamp)] $*"
    fi
}

phpunit_event_filter() {
    awk '
        /^PHPUnit Started/ { print; fflush(); next }
        /^Test Runner Started/ { print; fflush(); next }
        /^Test Suite Started \((Provider|Search|API|Integration|Indexing),/ {
            line = $0
            sub(/^Test Suite Started \(/, "▶ Suite: ", line)
            sub(/, [0-9]+ tests\)$/, "", line)
            print line
            fflush()
            next
        }
        /^Test Preparation Started \(/ {
            line = $0
            sub(/^Test Preparation Started \(/, "→ ", line)
            sub(/\)$/, "", line)
            print line
            fflush()
            next
        }
        /^Test Passed \(/ {
            line = $0
            sub(/^Test Passed \(/, "✓ ", line)
            sub(/\)$/, "", line)
            print line
            fflush()
            next
        }
        /^Test Failed \(/ || /^Test Errored \(/ || /^Test Skipped \(/ || /^Test Considered Risky \(/ || /^Test Marked Incomplete \(/ {
            print
            fflush()
            next
        }
        /^\[catalog-test / || /^\[keaolama-parser / {
            print
            fflush()
            next
        }
        /^PHPUnit Finished/ || /^Test Runner Finished/ {
            print
            fflush()
            next
        }
    '
}

cleanup_active_processes() {
    if [ -n "${ACTIVE_HEARTBEAT_PID:-}" ]; then
        kill "$ACTIVE_HEARTBEAT_PID" 2>/dev/null || true
        wait "$ACTIVE_HEARTBEAT_PID" 2>/dev/null || true
        ACTIVE_HEARTBEAT_PID=""
    fi
    if [ -n "${ACTIVE_CMD_PID:-}" ]; then
        # Kill full process group first (phpunit + tee + children), then fallback to PID.
        kill -- -"$ACTIVE_CMD_PID" 2>/dev/null || true
        kill "$ACTIVE_CMD_PID" 2>/dev/null || true
        wait "$ACTIVE_CMD_PID" 2>/dev/null || true
        ACTIVE_CMD_PID=""
    fi
}

# ─── Prune old report files (--cleanup) ────────────────────────────────────
# If --cleanup was supplied, delete report files (xml/json/txt/html) in the
# reports directory older than CLEANUP_DAYS (default 7) once the run finishes.
# Gated on CLEANUP_DAYS being set; never fails the script.
cleanup_old_reports() {
  [[ -z "${CLEANUP_DAYS:-}" ]] && return 0
  [[ "$CLEANUP_DAYS" =~ ^[0-9]+$ ]] || return 0
  [[ -d "$REPORTS_DIR" ]] || return 0
  echo "🧹 Removing report files older than $CLEANUP_DAYS day(s) from $REPORTS_DIR"
  find "$REPORTS_DIR" -maxdepth 1 -type f \
    \( -name '*.xml' -o -name '*.json' -o -name '*.txt' -o -name '*.html' \) \
    ! -name 'latest.json' \
    -mtime +"$CLEANUP_DAYS" -delete 2>/dev/null || true
}

usage() {
    echo "Usage: ./run-tests.sh [options]"
    echo ""
    echo "Options:"
    echo "  -v, --verbose       Live progress output (suite names, test starts/results, heartbeats)"
    echo "  --diagnose          Run diagnostics if there are failures or skips"
    echo "  --fast              Fast mode (default): skip Integration/Source, slow live-scrape test, MySQL only"
    echo "  --full              Run the complete suite (Integration/Source included)"
    echo "  --cleanup[=N]       Remove report files older than N days (default 7) on completion"
    echo "  -h, --help          Show this help and exit"
}

on_interrupt() {
    echo ""
    echo "⚠️  Interrupted. Stopping test run..."
    cleanup_active_processes
    exit 130
}

trap on_interrupt INT TERM
trap 'cleanup_active_processes; cleanup_old_reports' EXIT

run_with_heartbeat_to_report() {
    local description="$1"
    shift

    verbose_log "▶ $description"
    verbose_log "   Command: $*"

    if command -v setsid >/dev/null 2>&1; then
        setsid "$@" > >(tee "$TEXT_REPORT") 2>&1 &
    else
        "$@" > >(tee "$TEXT_REPORT") 2>&1 &
    fi
    local cmd_pid=$!
    ACTIVE_CMD_PID="$cmd_pid"
    local elapsed=0

    (
        while kill -0 "$cmd_pid" 2>/dev/null; do
            sleep "$HEARTBEAT_SECONDS"
            elapsed=$((elapsed + HEARTBEAT_SECONDS))
            if kill -0 "$cmd_pid" 2>/dev/null; then
                verbose_log "… still running ($elapsed s): $description"
            fi
        done
    ) &
    local heartbeat_pid=$!
    ACTIVE_HEARTBEAT_PID="$heartbeat_pid"

    set +e
    wait "$cmd_pid"
    local rc=$?
    set -e

    kill "$heartbeat_pid" 2>/dev/null || true
    wait "$heartbeat_pid" 2>/dev/null || true

    ACTIVE_HEARTBEAT_PID=""
    ACTIVE_CMD_PID=""
    if [ "$rc" -eq 0 ]; then
        verbose_log "✓ Completed: $description"
    else
        verbose_log "✗ Failed (exit $rc): $description"
    fi

    return "$rc"
}

run_phpunit_with_filtered_events() {
    verbose_log "▶ PHPUnit test execution"
    verbose_log "   Command: php $PHPUNIT --debug --display-errors --display-warnings --display-deprecations --display-notices --display-skipped --display-incomplete --display-phpunit-deprecations --log-junit $XML_REPORT"

    if command -v setsid >/dev/null 2>&1; then
        setsid stdbuf -oL -eL php "$PHPUNIT" \
            --debug \
            --display-errors \
            --display-warnings \
            --display-deprecations \
            --display-notices \
            --display-skipped \
            --display-incomplete \
            --display-phpunit-deprecations \
            --log-junit "$XML_REPORT" \
            "${PHPUNIT_FAST_ARGS[@]}" \
            > >(phpunit_event_filter | tee "$TEXT_REPORT") 2>&1 &
    else
        stdbuf -oL -eL php "$PHPUNIT" \
            --debug \
            --display-errors \
            --display-warnings \
            --display-deprecations \
            --display-notices \
            --display-skipped \
            --display-incomplete \
            --display-phpunit-deprecations \
            --log-junit "$XML_REPORT" \
            "${PHPUNIT_FAST_ARGS[@]}" \
            > >(phpunit_event_filter | tee "$TEXT_REPORT") 2>&1 &
    fi

    local cmd_pid=$!
    ACTIVE_CMD_PID="$cmd_pid"
    local elapsed=0

    (
        while kill -0 "$cmd_pid" 2>/dev/null; do
            sleep "$HEARTBEAT_SECONDS"
            elapsed=$((elapsed + HEARTBEAT_SECONDS))
            if kill -0 "$cmd_pid" 2>/dev/null; then
                verbose_log "… still running ($elapsed s): PHPUnit test execution"
            fi
        done
    ) &
    local heartbeat_pid=$!
    ACTIVE_HEARTBEAT_PID="$heartbeat_pid"

    set +e
    wait "$cmd_pid"
    local rc=$?
    set -e

    kill "$heartbeat_pid" 2>/dev/null || true
    wait "$heartbeat_pid" 2>/dev/null || true

    ACTIVE_HEARTBEAT_PID=""
    ACTIVE_CMD_PID=""

    if [ "$rc" -eq 0 ]; then
        verbose_log "✓ Completed: PHPUnit test execution"
    else
        verbose_log "✗ Failed (exit $rc): PHPUnit test execution"
    fi

    return "$rc"
}

# Function to run tests and generate reports
run_tests() {
    echo "=========================================="
    echo "🔍 Noiiolelo Test Suite"
    echo "=========================================="
    echo "📅 Started: $(date '+%Y-%m-%d %H:%M:%S HST')"
    echo ""

    # Check for verbose flag
    if [ "${VERBOSE:-0}" = "1" ]; then
        echo "🔊 Running in verbose mode (live progress output)..."
        echo "🧭 Verbose mode prints suite names, test starts/results, command lines, and heartbeat updates"
        if [ "${TRACE:-0}" = "1" ]; then
            echo "🧪 TRACE=1 enabled: using PHPUnit --debug event stream"
        fi
        echo ""

        # Capture the exit code explicitly: under `set -e` a bare failing call
        # would abort the script before the failure report is generated.
        EXIT_CODE=0
        if [ "${TRACE:-0}" = "1" ]; then
            run_with_heartbeat_to_report \
                "PHPUnit test execution (trace)" \
                php "$PHPUNIT" \
                --debug \
                --display-errors \
                --display-warnings \
                --display-deprecations \
                --display-notices \
                --display-skipped \
                --display-incomplete \
                --display-phpunit-deprecations \
                --log-junit "$XML_REPORT" "${PHPUNIT_FAST_ARGS[@]}" || EXIT_CODE=$?
        else
            run_phpunit_with_filtered_events || EXIT_CODE=$?
        fi
        
        echo ""
        echo "📊 Verbose run completed"
        echo "📄 Text report: $TEXT_REPORT"
    else
        if [ "$FAST" -eq 1 ]; then
            echo "🚀 Running tests (fast mode: Integration/Source excluded, MySQL-only providers)..."
        else
            echo "🚀 Running tests (full suite, quiet mode)..."
        fi
        echo ""
        
        # Run with JUnit XML output (capture exit code but don't exit on failure)
        set +e
        #timeout 120 php $PHPUNIT --log-junit "$XML_REPORT" --testdox > "$TEXT_REPORT" 2>&1
        php $PHPUNIT --log-junit "$XML_REPORT" --testdox "${PHPUNIT_FAST_ARGS[@]}" > "$TEXT_REPORT" 2>&1
        EXIT_CODE=$?
        set -e
    fi

    echo ""
    echo "=========================================="
    echo "📊 Processing Results"
    echo "=========================================="

    # Parse summary from testdox output
    if grep -q "Tests: " "$TEXT_REPORT"; then
        echo ""
        echo "Summary:"
        grep "Tests: " "$TEXT_REPORT" | tail -n 1
        echo ""
    fi

    # Generate JSON report from JUnit XML
    if [ -f "$XML_REPORT" ]; then
        echo "📝 Generating JSON report from $XML_REPORT..."
        verbose_log "▶ JUnit XML -> JSON conversion"

        python3 "$TEST_DIR/junit_to_json.py" \
            --xml "$XML_REPORT" \
            --json "$JSON_REPORT" \
            --skip-log "$SKIP_LOG" \
            2>&1 | tee -a "$TEXT_REPORT" \
            || echo "⚠️  JUnit XML -> JSON conversion failed"
        verbose_log "✓ JUnit XML -> JSON conversion finished"

        if [ -f "$JSON_REPORT" ]; then
            rm -f "$REPORT_DIR/latest.json"
            ln -s "$(basename "$JSON_REPORT")" "$REPORT_DIR/latest.json"
        fi

        # Remove intermediate XML file and skip-message sidecar
        rm -f "$XML_REPORT" "$SKIP_LOG"
    else
        echo "⚠️  JUnit XML not generated - JSON report skipped"
    fi

    echo ""
    echo "=========================================="
    echo "✨ Complete"
    echo "=========================================="
    echo "📄 Text report: $TEXT_REPORT"
    if [ -f "$JSON_REPORT" ]; then
        if [ "${DIAGNOSE:-0}" = "1" ]; then
            DIAGNOSE_SH="$(cd "$TEST_DIR" && while [ "$PWD" != "/" ]; do [ -f "$PWD/tests/diagnose.sh" ] && { echo "$PWD/tests/diagnose.sh"; break; }; cd ..; done)"
            if [ -n "$DIAGNOSE_SH" ] && [ -f "$DIAGNOSE_SH" ]; then
                echo "🔎 Running diagnostics..."
                bash "$DIAGNOSE_SH" "$JSON_REPORT"
            else
                echo "⚠️  Shared diagnose.sh not found (searched up from $TEST_DIR)"
            fi
        fi
        echo "📊 JSON report: $JSON_REPORT"
        echo "🌐 View in browser: $VIEW_DIR"
    fi
    echo ""

    return $EXIT_CODE
}

# Check for verbose flag
while [[ $# -gt 0 ]]; do
    case "$1" in
        -v|--verbose)
            export VERBOSE=1
            shift
            ;;
        --diagnose)
            export DIAGNOSE=1
            shift
            ;;
        --fast)
            FAST=1
            shift
            ;;
        --full)
            FAST=0
            shift
            ;;
        --cleanup)
            CLEANUP_DAYS=7
            if [[ $# -gt 1 && "$2" =~ ^[0-9]+$ ]]; then
                CLEANUP_DAYS="$2"
                shift 2
            else
                shift
            fi
            ;;
        --cleanup=*)
            CLEANUP_DAYS="${1#*=}"
            if [[ ! "$CLEANUP_DAYS" =~ ^[0-9]+$ ]]; then
                echo "Error: --cleanup requires a non-negative integer (got '$CLEANUP_DAYS')" >&2
                exit 2
            fi
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            echo "Run with --help to see usage." >&2
            exit 1
            ;;
    esac
done

# ─── Exclusive test run lock ────────────────────────────────────────────────
# Tests touch the shared MySQL database and live search services. Refuse to
# start when another run already holds this database's lock so concurrent runs
# cannot interfere with each other. flock releases automatically on exit/crash.
if ! command -v flock >/dev/null 2>&1; then
    echo "Error: flock is required to serialize test runs but was not found." >&2
    exit 1
fi
LOCK_DB_NAME="${DB_DATABASE:-}"
if [ -z "$LOCK_DB_NAME" ]; then
    LOCK_DB_NAME=$(grep -E '^DB_DATABASE=' "$SERVER_DIR/.env" 2>/dev/null | tail -1 | cut -d= -f2- | sed "s/^[\"']//; s/[\"'][[:space:]]*$//" || true)
fi
if [ -z "$LOCK_DB_NAME" ]; then
    echo "Error: DB_DATABASE is not set in the environment or $SERVER_DIR/.env" >&2
    exit 1
fi
TEST_DB_LOCK_FILE="${TMPDIR:-/tmp}/noiiolelo-tests-${LOCK_DB_NAME}.lock"
exec 9>>"$TEST_DB_LOCK_FILE"
if ! flock -n 9; then
    LOCK_HOLDER=$(tr '\n' ' ' < "$TEST_DB_LOCK_FILE" 2>/dev/null | sed 's/[[:space:]]*$//' || true)
    echo "Error: another test suite is already running against database '$LOCK_DB_NAME'" \
        "${LOCK_HOLDER:+($LOCK_HOLDER)}." >&2
    echo "       Wait for it to finish before starting another run." >&2
    exit 1
fi
printf 'pid=%s started=%s\n' "$$" "$(date -Iseconds)" > "$TEST_DB_LOCK_FILE"

if [ "$FAST" -eq 1 ]; then
    export NOIIOLELO_TEST_FAST=1
    PHPUNIT_FAST_ARGS=(--exclude-testsuite=Integration,Source --exclude-group=slow)
else
    unset NOIIOLELO_TEST_FAST
    PHPUNIT_FAST_ARGS=()
fi

# Run the tests
run_tests
EXIT_CODE=$?

exit $EXIT_CODE
