#!/usr/bin/env bash
# Runs the two regression tests in this directory against the pinned statamic/cms release, the way
# the README's "Verifying the set" describes, and fails unless each one tells stock from patched.
#
#   1. Clone statamic/cms at the tag composer.json pins and install its dependencies.
#   2. Copy the tests in and run each one on stock statamic/cms: each must FAIL.
#   3. Apply every patch in composer.json order with `git apply -p1`: each must apply. Applying the
#      first patch a second time must fail, which shows the apply step can report a patch that no
#      longer applies.
#   4. Run each test again: each must PASS.
#
# Usage: bash tests/check.sh [work-dir]
# The work directory defaults to a new temporary directory. It needs git, php, composer and network
# access. The .github/workflows/patches.yml job runs this script.

set -euo pipefail

repo=$(cd "$(dirname "$0")/.." && pwd -P)
work=${1:-$(mktemp -d)}
prefix='vendor/uams-web/patches-statamic-cms/'

pin=$(php -r '$c = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR); echo $c["require"]["statamic/cms"];' "$repo/composer.json")
patches=()
while IFS= read -r line; do patches+=("$line"); done < <(
    php -r '$c = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR); foreach ($c["extra"]["patches"]["statamic/cms"] as $p) { echo $p, "\n"; }' "$repo/composer.json"
)
tests=("$repo"/tests/*Test.php)

echo "statamic/cms pin: $pin"
echo "patches: ${#patches[@]}; tests: ${#tests[@]}"
[ "${#patches[@]}" -gt 0 ] || { echo "FAIL: no patches read from composer.json"; exit 2; }
[ -f "${tests[0]}" ] || { echo "FAIL: no test files under tests/"; exit 2; }

cms="$work/cms"
rm -rf "$cms"
git -c advice.detachedHead=false clone --quiet --depth 1 --branch "v$pin" https://github.com/statamic/cms.git "$cms"
echo "statamic/cms v$pin at $(git -C "$cms" rev-parse HEAD)"
# statamic/cms pins laravel/pint 1.16.0 as a dev dependency, and Composer refuses that version under a
# security advisory (PKSA-dsy9-9bhh-pkx6). The tests do not use Pint, so it is removed from this
# throwaway checkout rather than turning advisory blocking off for every package.
(cd "$cms" && composer remove --dev --no-update --no-interaction --quiet laravel/pint)
(cd "$cms" && composer update --no-interaction --no-progress --quiet)
cp "${tests[@]}" "$cms/tests/"

run_tests() {
    local want=$1 failed=0 t name rc
    for t in "${tests[@]}"; do
        name=$(basename "$t")
        set +e
        (cd "$cms" && vendor/bin/phpunit "tests/$name" > "$work/$name.$want.log" 2>&1)
        rc=$?
        set -e
        if [ "$want" = fail ] && [ "$rc" -eq 0 ]; then
            echo "FAIL: $name passed on stock statamic/cms v$pin, so it does not test its patch"; failed=1
        elif [ "$want" = pass ] && [ "$rc" -ne 0 ]; then
            echo "FAIL: $name failed with the patches applied (exit $rc)"; cat "$work/$name.$want.log"; failed=1
        else
            echo "ok: $name exit $rc on $( [ "$want" = fail ] && echo stock || echo patched )"
        fi
    done
    return "$failed"
}

status=0
run_tests fail || status=1

for p in "${patches[@]}"; do
    file="$repo/${p#"$prefix"}"
    if git -C "$cms" apply -p1 "$file"; then
        echo "ok: applied $(basename "$file")"
    else
        echo "FAIL: $(basename "$file") does not apply to statamic/cms v$pin"; exit 1
    fi
done

first="$repo/${patches[0]#"$prefix"}"
if git -C "$cms" apply -p1 --check "$first" 2>/dev/null; then
    echo "FAIL: control: $(basename "$first") applies a second time, so the apply step cannot detect a failure"; exit 2
fi
echo "ok: control: $(basename "$first") does not apply a second time"

run_tests pass || status=1

[ "$status" -eq 0 ] && echo "PASS: every test fails on stock and passes patched"
exit "$status"
