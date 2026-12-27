#!/bin/bash
# macOS: runs the suite on each PHP given, in one job:
#
#   bash .github/scripts/cells.sh "8.4:nts 8.4:zts 8.5:nts"
#
# A cell is <major.minor>:<nts|zts>. Each PHP is the Homebrew keg a user installs: php@<series>
# from Homebrew, php@<series>-zts from shivammathur/php. A keg or formula that is already there is
# used as it is; a missing one is installed. An install is judged by what it left, never by
# Homebrew's exit code: on a runner that already has another PHP linked, Homebrew installs the keg,
# cannot link it, and reports that as a failure, while this script runs each PHP from its own keg.
#
# PIE builds the extensions from their releases: GTK, GStreamer for the player the suite brings, POSI
# for the pixel buffers, kqueue for the loop's descriptor, and AppKit, with which the package lays a
# native view over a widget on macOS and leaves the Dock. GStreamer is Homebrew's, which shares GTK's
# GLib. Homebrew's GTK has no media module, so what plays here is the Topside player. PIE is Homebrew's own PIE, never another one on the PATH: PIE before 1.6 does not
# know PHP 8.6. It builds and does not install, so nothing is written into a keg that other jobs on
# the runner share. A module already in MODULES_DIR, restored from the workflow's cache, is not built
# again.
#
# Every PHP is run even after one fails, and so is every file, so one run shows all there is to fix.
# Each file has a PHP process of its own: a process has one GTK initialization and one application.
# The suite opens real windows, so the job needs a logged-in graphical session.
#
# Everything is made under the runner's temporary folder. The suite's PHP reads one ini folder made
# there and nothing else of the machine's, through PHPRC and PHP_INI_SCAN_DIR.
set -euo pipefail

CELLS="${1:?usage: cells.sh \"<major.minor>:<nts|zts> ...\"}"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="${RUNNER_TEMP:-$(mktemp -d)}/cells"
MODULES="${MODULES_DIR:-$WORK/modules}"
SUITE="$WORK/suite"
SUMMARY="${GITHUB_STEP_SUMMARY:-/dev/null}"
# The files run on each PHP, from the package's root.
FILES="${FILES:-tests/Unit/*Test.php tests/Feature/*Test.php}"
# A file that has not ended in this many seconds is hung: it is stopped, with its output so far.
FILE_LIMIT=300
# The same line composer.json asks for; kqueue is what Voyager's loop uses on macOS.
EXTENSIONS="posi:^0.12 kqueue:^0.12 gstreamer:^0.12 appkit:^0.12 gtk:^0.12.1"

export PATH="/opt/homebrew/bin:$PATH"
export HOMEBREW_NO_INSTALL_CLEANUP=1 HOMEBREW_NO_ENV_HINTS=1 XDEBUG_MODE=off
PREFIX="$(brew --prefix)"

rm -rf "$SUITE"
mkdir -p "$SUITE" "$MODULES"
rsync -a --exclude .git --exclude vendor --exclude composer.lock "$ROOT/" "$SUITE/"

# What PIE needs to build the extensions, and Composer.
for formula in pie composer autoconf gtk4 gstreamer pkgconf; do
    [[ -d "$PREFIX/opt/$formula" ]] || brew install --quiet "$formula" < /dev/null || true
    [[ -d "$PREFIX/opt/$formula" ]] || { echo "Homebrew did not install $formula" >&2; exit 1; }
done
PIE="$PREFIX/opt/pie/bin/pie"
COMPOSER="$PREFIX/opt/composer/bin/composer"
"$PIE" --version

printf '| PHP | Version | Suite | Files passed | Result |\n|---|---|---|---|---|\n' >> "$SUMMARY"

# run_cell <series> <nts|zts>: its last lines are what the summary says of it.
run_cell() {
    local series="$1" ts="$2" keg bin version ini one name constraint module log files=0 passed=0 failures="" started
    keg="php@$series"
    [[ "$ts" == nts ]] || keg="php@$series-zts"
    bin="$PREFIX/opt/$keg/bin"

    if [[ ! -x "$bin/php" ]]; then
        if [[ "$ts" == zts ]]; then
            # The newest series is an alias in this tap (php@8.6-zts is php-zts), and Homebrew
            # installs no alias from a tap it does not trust.
            { brew tap shivammathur/php && brew trust --tap shivammathur/php; } || true
            brew install --quiet "shivammathur/php/$keg" < /dev/null || true
        else
            brew install --quiet "$keg" < /dev/null || true
        fi
        [[ -x "$bin/php" ]] || { echo "Homebrew installed no PHP at $bin/php for $keg" >&2; return 1; }
    fi

    # A cell that got another PHP would pass while testing nothing it claims to.
    version="$(PHP_SERIES="$series" PHP_TS="$ts" "$bin/php" -n -r '
        $ts = PHP_ZTS ? "zts" : "nts";
        if (PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION !== getenv("PHP_SERIES") || $ts !== getenv("PHP_TS")) {
            fwrite(STDERR, "Expected PHP ".getenv("PHP_SERIES")." ".getenv("PHP_TS").", got ".PHP_VERSION." ".$ts.PHP_EOL);
            exit(1);
        }
        echo PHP_VERSION;')" || return 1
    echo "PHP $version $ts"

    ini="$WORK/ini-$series-$ts"
    rm -rf "$ini"
    mkdir -p "$ini/conf.d" "$MODULES/$series-$ts"
    : > "$ini/php.ini"
    # The php-config of a shivammathur/php keg can name its PHP binary "NONE", which PIE refuses. PIE and
    # the build are given one that names the keg's PHP and answers the rest from the keg's own.
    printf '#!/bin/sh\nif [ "$1" = --php-binary ]; then echo "%s"; else exec "%s" "$@"; fi\n' \
        "$bin/php" "$bin/php-config" > "$ini/php-config"
    chmod +x "$ini/php-config"
    for one in $EXTENSIONS; do
        name="${one%%:*}"
        constraint="${one#*:}"
        module="$MODULES/$series-$ts/$name.so"
        if [[ ! -f "$module" ]]; then
            log="$WORK/pie-$series-$ts-$name"
            rm -rf "$log"
            PIE_WORKING_DIRECTORY="$log" "$PIE" build "php-io-extensions/$name:$constraint" \
                --with-php-config="$ini/php-config" --no-interaction > "$log.log" 2>&1 \
                || { tail -n 60 "$log.log" >&2; echo "PIE did not build ext-$name for PHP $series $ts" >&2; return 1; }
            cp "$log"/*/vendor/php-io-extensions/"$name"/modules/"$name".so "$module" || return 1
        fi
        echo "extension=$module" > "$ini/conf.d/30-$name.ini"
    done

    on_cell() {
        (cd "$SUITE" && PHPRC="$ini" PHP_INI_SCAN_DIR="$ini/conf.d" "$@")
    }

    # shellcheck disable=SC2016
    on_cell "$bin/php" -r 'foreach (["posi", "kqueue", "gstreamer", "appkit", "gtk"] as $ext) {
        $version = phpversion($ext);
        if (!$version || !str_starts_with($version, "0.12.")) {
            fwrite(STDERR, "Expected ext-$ext 0.12.x, got ".($version ?: "missing").PHP_EOL);
            exit(1);
        }
        echo "ext-$ext $version", PHP_EOL;
    }' || return 1

    # One resolution per series; the other PHP of the series checks it can run what was resolved.
    if [[ "$resolved" != "$series" ]]; then
        on_cell "$bin/php" "$COMPOSER" update --prefer-stable --no-interaction --no-progress || return 1
        # A class that is not where PSR-4 looks for it fails here.
        on_cell "$bin/php" "$COMPOSER" dump-autoload --optimize --strict-psr --no-interaction || return 1
        resolved="$series"
    else
        on_cell "$bin/php" "$COMPOSER" check-platform-reqs --no-interaction --quiet || return 1
    fi

    started=$SECONDS
    for one in $(cd "$SUITE" && printf '%s\n' $FILES); do
        files=$((files + 1))
        # macOS has no timeout command; perl's alarm ends the PHP it becomes.
        if on_cell perl -e 'alarm shift; exec @ARGV or die "cannot run $ARGV[0]: $!"' "$FILE_LIMIT" \
            "$bin/php" -d memory_limit=128M vendor/bin/pest --ci --colors=never --fail-on-skipped "$one"; then
            passed=$((passed + 1))
        else
            failures+=" $(basename "$one" .php)"
        fi
    done
    [[ "$files" -gt 0 ]] || { echo "No test file was found" >&2; return 1; }

    printf '| %s %s | %s | %s s | %s of %s | %s |\n' "$series" "$ts" "$version" "$((SECONDS - started))" "$passed" "$files" "${failures:+failed:$failures}" >> "$SUMMARY"
    [[ -z "$failures" ]] || { echo "PHP $series $ts failed:$failures" >&2; return 1; }
}

resolved=""
failed=""
for cell in $CELLS; do
    series="${cell%%:*}"
    ts="${cell##*:}"
    [[ "$ts" == nts || "$ts" == zts ]] || { echo "$cell: the part after the colon is nts or zts" >&2; exit 1; }
    echo "::group::PHP $series $ts"
    if run_cell "$series" "$ts"; then
        echo "::endgroup::"
    else
        echo "::endgroup::"
        echo "::error::PHP $series $ts failed"
        failed+=" $series:$ts"
    fi
done
[[ -z "$failed" ]] || { echo "Failed:$failed" >&2; printf '\nFailed:%s\n' "$failed" >> "$SUMMARY"; exit 1; }
