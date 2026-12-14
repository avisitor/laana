#!/bin/bash
# Fixture-based browser migration suite for the Ulukau scraper.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1

VERBOSE=0
for arg in "$@"; do
    case "$arg" in
        -v|--verbose) VERBOSE=1 ;;
    esac
done

TS=$(date +"%Y%m%d-%H%M%S")
mkdir -p tests/reports ../../tests/reports || exit 1
RAW="tests/reports/raw-$TS.xml"
CONSOLE="tests/reports/console-$TS.txt"
SPEC="tests/reports/spec-$TS.txt"
SUMMARY="tests/reports/test-report-$TS.json"

if [ "$VERBOSE" = 1 ]; then
    node --test --test-reporter=spec --test-reporter=junit \
        --test-reporter-destination="$SPEC" --test-reporter-destination="$RAW" \
        tests/browser-migration.test.js >"$CONSOLE" 2>&1
    RC=$?
    cat "$SPEC" 2>/dev/null
    [ -s "$CONSOLE" ] && cat "$CONSOLE" >&2
else
    node --test --test-reporter=junit --test-reporter-destination="$RAW" \
        tests/browser-migration.test.js >"$CONSOLE" 2>&1
    RC=$?
fi

if [ ! -f "$RAW" ]; then
    echo "❌ No JUnit report produced by node --test" >&2
    tail -20 "$CONSOLE" >&2
    exit 1
fi

python3 - "$RAW" "$SUMMARY" <<'PY' || { echo "❌ Report conversion failed" >&2; exit 1; }
import sys, json, xml.etree.ElementTree as ET
from datetime import datetime

rawp, summaryp = sys.argv[1], sys.argv[2]
root = ET.parse(rawp).getroot()
if not root.get('name'):
    root.set('name', 'browser-migration')
suites = (root.findall('testsuite') or [root]) if root.tag == 'testsuites' else [root]
cases = []
for suite in suites:
    sname = suite.get('name', 'browser-migration')
    for tc in suite.findall('testcase'):
        status = 'passed'
        if tc.find('failure') is not None: status = 'failed'
        elif tc.find('error') is not None: status = 'error'
        elif tc.find('skipped') is not None: status = 'skipped'
        cases.append({
            'name': tc.get('name'),
            'class': tc.get('classname', sname),
            'suite': sname,
            'assertions': 1,
            'time': round(float(tc.get('time', 0.0)), 6),
            'status': status
        })
passed = sum(1 for c in cases if c['status'] == 'passed')
summary = {
    'timestamp': datetime.now().isoformat(),
    'suite_names': sorted(s.get('name', 'browser-migration') for s in suites),
    'total_suites': len(suites),
    'tests': len(cases),
    'assertions': len(cases),
    'failures': sum(1 for c in cases if c['status'] == 'failed'),
    'errors': sum(1 for c in cases if c['status'] == 'error'),
    'skipped': sum(1 for c in cases if c['status'] == 'skipped'),
    'time': round(sum(c['time'] for c in cases), 6),
    'success_rate': round(passed / len(cases) * 100, 2) if cases else 0.0,
    'skipped_tests': [],
    'test_cases': cases
}
json.dump(summary, open(summaryp, 'w'), indent=2)
print(f"✅ tests={summary['tests']} failures={summary['failures']} skipped={summary['skipped']} success_rate={summary['success_rate']}%")
PY

if ! cp "$SUMMARY" "../../tests/reports/test-report-$TS-ulukau.json"; then
    echo "❌ Failed to copy report to root tests/reports" >&2
    exit 1
fi
echo "📄 JSON report: $SUMMARY"
exit "$RC"
