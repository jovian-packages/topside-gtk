#!/bin/bash
# Linux: inside a container of one release on one CPU, runs the suite on both PHPs of each series
# given, in one job:
#
#   docker run --rm --platform linux/arm64 -v "$PWD:/src:ro" -v "$TEMP/cells:/cells" \
#       ubuntu:noble bash /src/.github/scripts/linux-cells.sh "8.4 8.5 8.6"
#
# Nothing is compiled here. Each PHP and each extension is the apt package a user installs:
#   zts  php<series>-zts from the php-io-extensions apt repository
#   nts  php<series> from the release itself, or from packages.sury.org where the release does not
#        carry that series
# The extensions come from the php-io-extensions repository for both: GTK, GStreamer for the player the
# suite brings, POSI for the pixel buffers, and epoll for the loop's descriptor. A PHP or an extension that is not packaged fails the job.
#
# The suite runs as an ordinary user on virtual X11 displays. Each file has a PHP process, a display
# and a session bus of its own, which keeps each GtkApplication's registration apart. GTK's own media
# module has to be there, or the widgets would be tested with the Topside player alone.
#
# Every PHP is run even after one fails, and so is every file, so one run shows all there is to fix.
set -euo pipefail

SERIES_LIST="${1:?usage: linux-cells.sh \"<major.minor> ...\"}"

SOURCE=/src
SUMMARY=/cells/summary.md
WORK=/work
SUITE=$WORK/suite
REPOSITORY=https://php-io-extensions.github.io/apt
export DEBIAN_FRONTEND=noninteractive

mkdir -p /cells "$SUITE"
: > "$SUMMARY"

# package <name> ...: installs them, quietly.
package() {
    apt-get install -y -qq --no-install-recommends "$@" < /dev/null > /dev/null
}

started=$SECONDS
apt-get update -qq
package ca-certificates curl composer unzip
. /etc/os-release

install -d /etc/apt/keyrings
curl -fsSL --retry 4 "$REPOSITORY/key.gpg" -o /etc/apt/keyrings/php-io-extensions.gpg
echo "deb [signed-by=/etc/apt/keyrings/php-io-extensions.gpg] $REPOSITORY $VERSION_CODENAME main" \
    > /etc/apt/sources.list.d/php-io-extensions.list

# A series the release does not carry comes from packages.sury.org, where its users get it.
for series in $SERIES_LIST; do
    if [[ -z "$(apt-cache search --names-only "^php${series}-cli\$")" ]]; then
        curl -fsSL --retry 4 -o /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb
        dpkg -i /tmp/debsuryorg-archive-keyring.deb > /dev/null
        echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ ${VERSION_CODENAME} main" \
            > /etc/apt/sources.list.d/sury-php.list
        break
    fi
done
apt-get update -qq

# GTK with its media module, the codecs of the media the suite plays, the display, and the icons and
# settings GTK reads.
package libgtk-4-dev libglib2.0-bin libgtk-4-media-gstreamer \
    gstreamer1.0-plugins-base gstreamer1.0-plugins-good gstreamer1.0-plugins-bad gstreamer1.0-libav \
    xvfb xauth dbus dbus-daemon libgl1-mesa-dri libglx-mesa0 libegl-mesa0 \
    fonts-dejavu-core adwaita-icon-theme gsettings-desktop-schemas

# The suite runs from a copy, so the checkout stays as it was.
tar -C "$SOURCE" --exclude=./.git --exclude=./vendor --exclude=./composer.lock -cf - . | tar -C "$SUITE" --no-same-owner -xf -
useradd --create-home tester
chown -R tester: "$WORK"

# as_tester <command>: runs it in the copy as an ordinary user.
as_tester() {
    (cd "$SUITE" && runuser -u tester -- env HOME=/home/tester "$@")
}

# on_display <command>: runs it on an X11 display and a session bus made for it alone.
on_display() {
    as_tester GDK_BACKEND=x11 GTK_A11Y=none LIBGL_ALWAYS_SOFTWARE=1 \
        dbus-run-session -- xvfb-run -a -s "-screen 0 1280x1024x24 -noreset" "$@"
}
# A file that has not ended in this many seconds is hung.
FILE_LIMIT=300

printf '| PHP | Version | Suite | Files passed | Result |\n|---|---|---|---|---|\n' >> "$SUMMARY"

# run_cell <series> <nts|zts>
run_cell() {
    local series="$1" ts="$2" php version suite_started files passed failures ext file
    if [[ "$ts" == zts ]]; then
        php="php$series-zts"
        package "$php" || return 1
    else
        php="php$series"
        # xml for the suite's runner; mbstring, curl and intl for the release's Composer.
        package "$php-cli" "$php-xml" "$php-mbstring" "$php-curl" "$php-intl" "$php-zip" || return 1
    fi

    # A cell that got another PHP would pass while testing nothing it claims to.
    version="$(PHP_SERIES="$series" PHP_TS="$ts" "$php" -r '
        $ts = PHP_ZTS ? "zts" : "nts";
        if (PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION !== getenv("PHP_SERIES") || $ts !== getenv("PHP_TS")) {
            fwrite(STDERR, "Expected PHP ".getenv("PHP_SERIES")." ".getenv("PHP_TS").", got ".PHP_VERSION." ".$ts.PHP_EOL);
            exit(1);
        }
        echo PHP_VERSION, ", ", PHP_INT_SIZE * 8, "-bit";')" || return 1
    echo "PHP $version $ts"

    for ext in posi epoll gstreamer gtk; do
        package "$php-$ext" || return 1
    done
    # shellcheck disable=SC2016
    "$php" -r 'foreach (["posi", "epoll", "gstreamer", "gtk"] as $ext) {
        $version = phpversion($ext);
        if (!$version || !str_starts_with($version, "0.12.")) {
            fwrite(STDERR, "Expected ext-$ext 0.12.x, got ".($version ?: "missing").PHP_EOL);
            exit(1);
        }
        echo "ext-$ext $version", PHP_EOL;
    }' || return 1

    # One resolution per series; the other PHP of the series checks it can run what was resolved.
    if [[ "$resolved" != "$series" ]]; then
        as_tester "$php" /usr/bin/composer update --prefer-stable --no-interaction --no-progress || return 1
        # A class that is not where PSR-4 looks for it fails here.
        as_tester "$php" /usr/bin/composer dump-autoload --optimize --strict-psr --no-interaction || return 1
        resolved="$series"
    else
        as_tester "$php" /usr/bin/composer check-platform-reqs --no-interaction --quiet || return 1
    fi

    # shellcheck disable=SC2016
    on_display "$php" -r 'if (!gtk_init_check() || GtkMediaFile::new()->typeName() === "GtkNoMediaFile") {
        fwrite(STDERR, "GTK could not open X11 or load its media module.".PHP_EOL);
        exit(1);
    }' || return 1

    suite_started=$SECONDS
    files=0 passed=0 failures=""
    for file in $(cd "$SUITE" && printf '%s\n' tests/Unit/*Test.php tests/Feature/*Test.php); do
        files=$((files + 1))
        if on_display timeout --signal=KILL "$FILE_LIMIT" \
            "$php" -d memory_limit=128M vendor/bin/pest --ci --colors=never --fail-on-skipped "$file"; then
            passed=$((passed + 1))
        else
            failures+=" $(basename "$file" .php)"
        fi
    done

    printf '| %s %s | %s | %s s | %s of %s | %s |\n' "$series" "$ts" "$version" "$((SECONDS - suite_started))" "$passed" "$files" "${failures:+failed:$failures}" >> "$SUMMARY"
    [[ -z "$failures" ]] || { echo "PHP $series $ts failed:$failures" >&2; return 1; }
}

resolved=""
failed=""
for series in $SERIES_LIST; do
    for ts in nts zts; do
        echo "::group::PHP $series $ts"
        if run_cell "$series" "$ts"; then
            echo "::endgroup::"
        else
            echo "::endgroup::"
            echo "::error::PHP $series $ts failed"
            failed+=" $series:$ts"
        fi
    done
done

printf '\nThe whole job took %s s inside the container, the installs included.\n' "$((SECONDS - started))" >> "$SUMMARY"
[[ -z "$failed" ]] || { echo "Failed:$failed" >&2; printf '\nFailed:%s\n' "$failed" >> "$SUMMARY"; exit 1; }
