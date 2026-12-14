#!/bin/bash
# Fixture-based browser migration suite for the Ulukau scraper.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1

TS=$(date +"%Y%m%d-%H%M%S")
mkdir -p tests/reports ../../tests/reports
RAW="tests/reports/raw-$TS.xml"
SUMMARY="tests/reports/test-report-$TS.json"

node --test --test-reporter=junit --test-reporter-destination="$RAW" tests/browser-migration.test.js >/dev/null 2>&1
RC=$?

if [ ! -f "$RAW" ]; then
    echo "❌ No JSON report produced by node --test" >&2
    exit 1
fi

python3 - "$RAW" "$SUMMARY" <<'PY'
import sys, json, xml.etree.ElementTree as ET
from datetime import datetime

rawp, summaryp = sys.argv[1], sys.argv[2]
root = ET.parse(rawp).getroot()
suites = (root.findall('testsuite') or [root]) if root.tag == 'testsuites' else [root]
cases = []
for suite in suites:
    sname = suite.get('name', 'unknown')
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
    'suite_names': sorted(s.get('name', 'unknown') for s in suites),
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

cp "$SUMMARY" "../../tests/reports/test-report-$TS-ulukau.json"
echo "📄 JSON report: $SUMMARY"
exit "$RC"
