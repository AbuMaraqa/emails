#!/usr/bin/env bash
#
# Puts the maraqa_identity_manager plugin into FastPanel's Roundcube, switches it on and off, and puts
# the old signatures back. docs/roundcube-plugin.md tells the owner what to run, one line for each step.
#
#   install.sh trial name@domain      only this mailbox (the first step, and after it any other time)
#   install.sh add name@domain        one more mailbox
#   install.sh all                    everyone
#   install.sh off                    the plugin is out, in one step
#   install.sh status                 changes nothing
#   install.sh restore name@domain    the old name and signature of one mailbox (or --all)
#
# Everything is checked before anything changes. What changes is backed up first, and goes back by
# itself when the webmail's sign-in page does not answer as before. Running it again is safe, and is
# the repair after a FastPanel update.
#
# For a server laid out differently: MARAQA_RC, MARAQA_WEBMAIL, MARAQA_PLATFORM, MARAQA_BACKUPS, and
# MARAQA_PHP with MARAQA_USER when the PHP that serves the webmail cannot be told.

set -Eeuo pipefail
umask 077
export LC_ALL=C.UTF-8

NAME=maraqa_identity_manager
RC="${MARAQA_RC:-/usr/share/fastpanel2-roundcube}"
WEBMAIL="${MARAQA_WEBMAIL:-https://mail.maraqatech.com:8888/webmail/}"
PLATFORM="${MARAQA_PLATFORM:-https://id.maraqatech.com}"
BACKUPS="${MARAQA_BACKUPS:-/root/maraqa-roundcube-backup}"
ENDPOINT="${PLATFORM%/}/api/v1/roundcube/identity"
PLUGIN="$RC/plugins/$NAME"
CONFIG="$RC/config/config.inc.php"
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
COMMAND="${1:-}"
TARGET="${2:-}"

WORK=''          # our folder for temporary files, removed at the end
PHP=''           # the PHP that serves Roundcube, its command line version
WEB_USER=''      # and the user it runs as
SECRET=''
TITLE=''         # of the sign-in page, before any change
BACKUP=''        # where this run's copies are
STAGED=''        # a half-written file or folder next to the one it replaces
CHANGED=0        # 1 while a failure has to be undone
OLD_PLUGIN=''    # the plugin's folder as it was, until everything is fine
NEW_PLUGIN=0     # 1 once ours is in its place

# --- What the owner reads -------------------------------------------------------------------------

say() { printf '%s\n' "$*"; }

finish() {
    say ''
    [ $# -eq 0 ] || printf '%s\n' "$@"
    say '=== تم ==='
}

# Stops with the reason. What was changed so far goes back first.
fail() {
    trap - ERR
    set +e
    local undone='لم يتغيّر شيء.'

    if [ "$CHANGED" = 1 ]; then
        undo
        undone="$UNDONE"
    fi

    { say ''; say '=== لم يتم ==='; printf '%s\n' "$@"; say "$undone"; } >&2
    exit 1
}

clean_up() {
    [ -z "$STAGED" ] || rm -rf -- "$STAGED"
    [ -z "$OLD_PLUGIN" ] || rm -rf -- "$OLD_PLUGIN"
    [ -z "$WORK" ] || rm -rf -- "$WORK"
}

trap clean_up EXIT
trap 'fail "توقف التثبيت عند السطر $LINENO لسبب غير متوقع."' ERR
trap 'fail "أُوقف التثبيت."' INT TERM HUP

# --- Finding out ----------------------------------------------------------------------------------

need_mailbox() {
    TARGET="${TARGET,,}"
    [[ "$TARGET" =~ ^[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+$ ]] \
        || fail 'اكتب عنوان البريد كاملًا بعد الأمر، مثل:' "bash install.sh $COMMAND name@example.com"
}

check_server() {
    [ "$(id -u)" = 0 ] || fail 'شغّل الأمر بحساب root.'

    local tool
    for tool in curl runuser mktemp readlink sed grep; do
        command -v "$tool" > /dev/null || fail "الأداة $tool غير موجودة على الخادم."
    done

    local version
    version="$(sed -n "s/.*'RCMAIL_VERSION', *'\([^']*\)'.*/\1/p" "$RC/program/include/iniset.php" 2> /dev/null || true)"
    [ -n "$version" ] || fail "لم أجد Roundcube في هذا المجلد: $RC"
    [[ "$version" == 1.6.* ]] || fail "إصدار Roundcube هنا هو $version، وهذه الإضافة مجرّبة على 1.6 فقط."
    [ -f "$CONFIG" ] || fail "لم أجد ملف إعداد Roundcube: $CONFIG"
    say "وجدت Roundcube $version"

    if command -v flock > /dev/null && [ -d /run/lock ]; then
        exec 9> /run/lock/maraqa-roundcube.lock
        flock -w 5 9 || fail 'نسخة أخرى من هذا الأمر تعمل الآن. انتظر حتى تنتهي.'
    fi

    # What a run that was killed left behind.
    rm -rf -- /tmp/maraqa-roundcube.* "$RC/plugins/.$NAME."* "$(dirname "$(readlink -f "$CONFIG")")/.maraqa-config."*

    # Read by the web server's user too: the platform's folder is closed to it.
    WORK="$(mktemp -d /tmp/maraqa-roundcube.XXXXXX)"
    chmod 711 "$WORK"
    mkdir -m 755 "$WORK/source"
    cp -R "$SOURCE/$NAME" "$SOURCE/install-helper.php" "$WORK/source/"
    rm -f "$WORK/source/$NAME/config.inc.php"
    chmod -R u=rwX,go=rX "$WORK/source"
}

# The sign-in page, as a browser sees it. Certificates are not checked: nothing is sent, and a problem
# with the webmail's own is not ours to stop at.
read_page() {
    local code
    code="$(curl -ksSL --max-redirs 3 -m 20 -o "$WORK/page" -w '%{http_code}' "$WEBMAIL" 2> /dev/null)" || return 1
    [ "$code" = 200 ] && grep -q 'rcmloginuser' "$WORK/page" || return 1
    PAGE_TITLE="$(tr '\n' ' ' < "$WORK/page" | sed -n 's/.*<title>\([^<]*\)<\/title>.*/\1/p')"
    [ -n "$PAGE_TITLE" ]
}

# Lines of "<parent> <pool> <pid> <processor time in microseconds>" for every php-fpm worker.
list_workers() {
    local folder title rest time
    for folder in /proc/[0-9]*; do
        title="$(tr '\0' ' ' < "$folder/cmdline" 2> /dev/null)" || continue
        [[ "$title" == 'php-fpm: pool '* ]] || continue
        rest="$(cat "$folder/stat" 2> /dev/null)" || continue
        rest="${rest##*) }"
        # shellcheck disable=SC2086
        set -- $rest
        title="${title#php-fpm: pool }"
        # Counted in nanoseconds; where the kernel does not, in hundredths of a second.
        if time="$(cut -d' ' -f1 "$folder/schedstat" 2> /dev/null)" && [ "${time:-0}" -gt 0 ]; then
            time=$((time / 1000))
        else
            time=$(((${12} + ${13}) * 10000))
        fi
        printf '%s %s %s %s\n' "$2" "${title%% *}" "${folder#/proc/}" "$time"
    done
}

# Which php-fpm really serves the webmail: the pool that works while its sign-in page is asked for.
# The server has several masters, and no file says it for sure.
find_php() {
    if [ -n "${MARAQA_PHP:-}" ] && [ -n "${MARAQA_USER:-}" ]; then
        PHP="$MARAQA_PHP"
        WEB_USER="$MARAQA_USER"
    else
        local try i best='' parent pool pid binary version candidate
        # shellcheck disable=SC2034
        for try in 1 2 3; do
            list_workers > "$WORK/before"
            for i in {1..15}; do
                curl -ksS -m 20 -o /dev/null "$WEBMAIL" 2> /dev/null || true
            done
            list_workers > "$WORK/after"
            # A worker that is new since has done all its work for us.
            awk 'NR == FNR { old[$3] = $4; next } { sum[$1 " " $2] += $4 - old[$3]; pid[$1 " " $2] = $3 }
                END { for (key in sum) printf "%d %s %s\n", sum[key], key, pid[key] }' "$WORK/before" "$WORK/after" | sort -rn > "$WORK/pools"
            # A millisecond a page at least, and three times as much as any other pool did meanwhile.
            best="$(awk 'NR == 1 && $1 >= 15000 { first = $1; line = $0 } NR == 2 && $1 * 3 > first { line = "" } END { print line }' "$WORK/pools")"
            [ -z "$best" ] || break
        done
        [ -n "$best" ] || { find_php_failed; return 1; }

        read -r _ parent pool pid <<< "$best"
        binary="$(readlink "/proc/$parent/exe")"
        binary="${binary% (deleted)}"
        WEB_USER="$(stat -c %U "/proc/$pid")"
        version="$("$binary" -v 2> /dev/null | sed -n '1s/^PHP \([0-9.]*\).*/\1/p')"

        # /usr/sbin/php-fpm8.3 -> /usr/bin/php8.3, /opt/php84/sbin/php-fpm -> /opt/php84/bin/php
        candidate="$(basename "$binary")"
        candidate="$(dirname "$(dirname "$binary")")/bin/${candidate/php-fpm/php}"
        if [ -x "$candidate" ] && [ -n "$version" ] && [ "$("$candidate" -v 2> /dev/null | sed -n '1s/^PHP \([0-9.]*\).*/\1/p')" = "$version" ]; then
            PHP="$candidate"
        fi
        say "يشغّل الويب ميل: PHP $version، المجموعة $pool، المستخدم $WEB_USER"
    fi

    [ -x "$PHP" ] && id "$WEB_USER" > /dev/null 2>&1 && [ "$WEB_USER" != root ] || { find_php_failed; return 1; }
}

find_php_failed() {
    PHP=''
    PHP_HELP='لم أستطع التأكد من نسخة PHP التي تشغّل الويب ميل. أرسل هذا السطر وما تحته لمن يساعدك:'
    PHP_HELP+=$'\n'"$(head -5 "$WORK/pools" 2> /dev/null || true)"
}

# Roundcube's PHP as Roundcube's user, with nothing of root's environment.
as_web() {
    runuser -u "$WEB_USER" -- env -i PATH=/usr/bin:/bin LC_ALL=C.UTF-8 "$PHP" "$@"
}

helper() { as_web "$WORK/source/install-helper.php" "$@"; }

# Says nothing of what is wrong but the line: PHP would print the line itself, passwords and all.
lint() {
    local answer
    answer="$("$PHP" -l "$1" 2>&1)" && return 0
    LINT_LINE="$(sed -n 's/.* on line \([0-9]*\).*/\1/p' <<< "$answer" | head -1)"
    return 1
}

# The plugin's settings so far: those in place, or our own copy when FastPanel removed the plugin.
find_settings() {
    local file
    mkdir -m 750 "$WORK/old"
    chgrp "$(id -gn "$WEB_USER")" "$WORK/old"

    for file in "$PLUGIN/config.inc.php" "$BACKUPS/config.inc.php"; do
        [ -f "$file" ] || continue
        cp "$file" "$WORK/old/config.inc.php"
        chgrp "$(id -gn "$WEB_USER")" "$WORK/old/config.inc.php"
        chmod 640 "$WORK/old/config.inc.php"
        if SECRET="$(helper secret "$WORK/old/config.inc.php" 2> /dev/null)" && [ -n "$SECRET" ]; then
            return 0
        fi
        rm -f "$WORK/old/config.inc.php"
    done

    SECRET=''
    return 1
}

ask_secret() {
    say ''
    say 'الصق السر الذي أعطاك إياه أمر المنصة roundcube:secret ثم اضغط Enter. لن يظهر على الشاشة.'
    SECRET=''
    IFS= read -rs SECRET || true
    say ''
    SECRET="${SECRET//[[:space:]]/}"
    [[ "$SECRET" =~ ^[0-9a-fA-F]{64}$ ]] || fail 'هذا ليس السر: هو 64 حرفًا من الأرقام ومن a إلى f، بلا علامات اقتباس.'
}

# Asks the platform as the plugin will, from the same PHP and user.
check_platform() {
    local answer address
    answer="$(printf '%s' "$SECRET" | helper check "$ENDPOINT" "$1" 2> /dev/null | tail -1)" || answer='error'

    case "$answer" in
        managed) say "المنصة تجيب، وللبريد $1 توقيع منشور." ;;
        unmanaged) [ "$COMMAND" = all ] && say 'المنصة تجيب.' \
            || say "المنصة تجيب، لكن البريد $1 بلا توقيع منشور فيها، فلن يتغيّر فيه شيء حتى تنشره." ;;
        401) return 41 ;;
        403)
            address="$(curl -sS -m 10 -o /dev/null -w '%{local_ip}' "$PLATFORM" 2> /dev/null || true)"
            fail 'المنصة رفضت عنوان هذا الخادم (403).' \
                "أضف العنوان إلى ROUNDCUBE_ALLOWED_IPS في ملف .env للمنصة: ${address:-غير معروف}" \
                'افصل بين العناوين بفاصلة، ثم شغّل php artisan optimize، ثم أعد هذا الأمر.' ;;
        404) fail 'المنصة تقول إن الخدمة مطفأة (404).' \
            'السطر ROUNDCUBE_SECRET فارغ في ملف .env للمنصة، أو لم تشغّل php artisan optimize بعده، أو لم تُحدَّث المنصة بعد.' ;;
        422) fail "المنصة لم تقبل عنوان البريد (422): $1" ;;
        429) fail 'طلبات كثيرة على المنصة (429). انتظر دقيقة ثم أعد الأمر.' ;;
        no-curl) fail 'نسخة PHP هذه بلا curl. ثبّت الحزمة php-curl لها ثم أعد الأمر.' ;;
        5[0-9][0-9]) fail "المنصة فيها عطل أو قيد التحديث ($answer). افتحها في المتصفح وتأكد أنها تعمل، ثم أعد الأمر." ;;
        *certificate* | *SSL* | *TLS*) fail 'شهادة الأمان للمنصة غير صالحة من هذا الخادم.' "$answer" ;;
        error*) fail "لم يصل هذا الخادم إلى المنصة: $PLATFORM" "${answer#error }" ;;
        *) fail "أجابت المنصة بشيء غير متوقع: $answer" ;;
    esac
}

# The secret we have, or the one the owner pastes when there is none or the platform refuses it.
settle_secret() {
    local code=0

    if find_settings; then
        check_platform "$1" || code=$?
        [ "$code" != 0 ] || return 0
        say 'المنصة رفضت السر المحفوظ هنا.'
    elif [ "$COMMAND" = add ]; then
        fail 'لا توجد إعدادات سابقة للإضافة. ابدأ بهذا الأمر:' "bash install.sh trial $TARGET"
    fi

    code=0
    ask_secret
    check_platform "$1" || code=$?
    [ "$code" = 0 ] || fail 'المنصة رفضت السر (401).' \
        'انسخه من جديد كما هو من السطر ROUNDCUBE_SECRET في ملف .env للمنصة، وشغّل هناك php artisan optimize.' \
        'وإن كان صحيحًا فساعة الخادم غير مضبوطة بأكثر من دقيقة.'
}

# --- Changing -------------------------------------------------------------------------------------

make_backup() {
    local folder number=1 options database tables
    mkdir -p "$BACKUPS"
    chmod 700 "$BACKUPS"
    folder="$BACKUPS/$(date +%F-%H%M%S)"
    BACKUP="$folder"
    until mkdir -m 700 "$BACKUP" 2> /dev/null; do
        number=$((number + 1))
        [ "$number" -lt 100 ] || fail "لم أستطع إنشاء مجلد النسخة الاحتياطية في $BACKUPS"
        BACKUP="$folder-$number"
    done

    cp -L --preserve=all "$CONFIG" "$BACKUP/roundcube-config.inc.php"
    [ ! -d "$PLUGIN" ] || cp -a "$PLUGIN" "$BACKUP/$NAME"
    [ "${1:-}" = tables ] || return 0

    options="$WORK/database.cnf"
    helper database "$RC" > "$options" 2> /dev/null || fail 'لم أستطع قراءة إعداد قاعدة بيانات Roundcube.'
    database="$(sed -n 's/^# database=//p' "$options")"
    tables="$(sed -n 's/^# tables=//p' "$options")"
    grep -q '^# type=mysqli\?$' "$options" || fail 'قاعدة بيانات Roundcube ليست MySQL، فلا أعرف كيف أنسخها.'

    local dump
    dump="$(command -v mysqldump || command -v mariadb-dump)" || fail 'الأداة mysqldump غير موجودة على الخادم.'
    # shellcheck disable=SC2086
    "$dump" --defaults-extra-file="$options" --single-transaction --no-tablespaces --default-character-set=utf8mb4 \
        "$database" $tables > "$BACKUP/users-identities.sql" 2> "$WORK/dump.log" \
        && grep -q 'Dump completed' "$BACKUP/users-identities.sql" \
        || fail 'لم تُنسخ جداول Roundcube احتياطيًا.' "$(grep -vi 'warning' "$WORK/dump.log" | head -2)"
    rm -f "$options"
    say "نسخة احتياطية: $BACKUP"
}

# Replaces the file behind the symlink in one move, with its own owner and mode.
put_config() {
    local file
    file="$(readlink -f "$CONFIG")"
    STAGED="$(mktemp "$(dirname "$file")/.maraqa-config.XXXXXX")"
    cp --preserve=all "$file" "$STAGED"
    cat "$1" > "$STAGED"
    mv -f "$STAGED" "$file"
    STAGED=''
}

put_plugin() {
    STAGED="$(mktemp -d "$RC/plugins/.$NAME.XXXXXX")"
    cp -R "$WORK/source/$NAME/." "$STAGED/"
    cp "$WORK/settings" "$STAGED/config.inc.php"
    chown -R root:root "$STAGED"
    chmod -R u=rwX,go=rX "$STAGED"
    chgrp "$(id -gn "$WEB_USER")" "$STAGED/config.inc.php"
    chmod 640 "$STAGED/config.inc.php"

    if [ -e "$PLUGIN" ]; then
        mv "$PLUGIN" "$STAGED.old"
        OLD_PLUGIN="$STAGED.old"
    fi
    mv "$STAGED" "$PLUGIN"
    NEW_PLUGIN=1
    STAGED=''
}

# Everything as it was before this run. Says in UNDONE how that went.
undo() {
    CHANGED=0
    put_config "$BACKUP/roundcube-config.inc.php"
    [ "$NEW_PLUGIN" = 0 ] || rm -rf -- "$PLUGIN"
    [ -z "$OLD_PLUGIN" ] || mv "$OLD_PLUGIN" "$PLUGIN"
    OLD_PLUGIN=''
    sleep 3

    if [ -z "$TITLE" ] || { read_page && [ "$PAGE_TITLE" = "$TITLE" ]; }; then
        UNDONE='أعدت كل شيء كما كان، والويب ميل يعمل.'
    else
        UNDONE="أعدت الملفات كما كانت، لكن صفحة الويب ميل لا تجيب الآن. النسخة الاحتياطية في $BACKUP"
    fi
}

# PHP keeps compiled files for two seconds before it looks at them again.
page_is_fine() {
    local i
    sleep 3
    for i in 1 2 3; do
        read_page && [ "$PAGE_TITLE" = "$TITLE" ] || return 1
    done
}

# New text of Roundcube's configuration in $WORK/roundcube-config, checked. 1 when it is already so.
prepare_config() {
    local code=0
    "$PHP" "$WORK/source/install-helper.php" block "$1" < "$CONFIG" > "$WORK/roundcube-config" || code=$?
    [ "$code" != 5 ] || fail "في ملف إعداد Roundcube سطر آخر يذكر $NAME كُتب باليد." 'احذفه ثم أعد هذا الأمر. الملف:' "$(readlink -f "$CONFIG")"
    [ "$code" = 0 ] && [ -s "$WORK/roundcube-config" ] || fail 'لم أستطع تجهيز ملف إعداد Roundcube.'
    ! cmp -s "$CONFIG" "$WORK/roundcube-config"
}

# trial, add, all
install() {
    local mailbox file is_new=1 state

    if [ "$COMMAND" = all ]; then
        mailbox="check@${PLATFORM##*//}"
        mailbox="${mailbox%%[:/]*}"
        [[ "$mailbox" == *.* ]] || mailbox='check@example.com'
    else
        need_mailbox
        mailbox="$TARGET"
    fi

    check_server
    read_page || fail 'صفحة الويب ميل لا تجيب كما يجب قبل أي تغيير، فلن ألمس شيئًا. الصفحة:' "$WEBMAIL"
    TITLE="$PAGE_TITLE"
    find_php || fail "$PHP_HELP"

    lint "$CONFIG" || fail "في ملف إعداد Roundcube خطأ قديم في السطر ${LINT_LINE:-؟}، فلن ألمسه:" "$(readlink -f "$CONFIG")"
    while IFS= read -r file; do
        lint "$file" || fail "ملف من ملفات الإضافة لا يعمل مع نسخة PHP هذه: ${file#"$WORK/source/"}"
    done < <(find "$WORK/source" -name '*.php' -o -name '*.inc')

    settle_secret "$mailbox"
    printf '%s' "$SECRET" | helper settings "$COMMAND" "$TARGET" "$WORK/old/config.inc.php" "$ENDPOINT" > "$WORK/settings" \
        || fail 'لم أستطع تجهيز إعداد الإضافة.'
    lint "$WORK/settings" || fail 'إعداد الإضافة الجديد غير صالح.'
    prepare_config on || is_new=0
    lint "$WORK/roundcube-config" || fail 'ملف إعداد Roundcube لا يقبل سطر الإضافة.'

    make_backup tables

    CHANGED=1
    put_plugin
    [ "$is_new" = 0 ] || put_config "$WORK/roundcube-config"

    state="$(helper state "$RC" "$mailbox" 2> /dev/null)" || state=''
    [ "${state%%$'\n'*}" = covers ] || fail 'Roundcube لم يحمّل الإضافة بعد تركيبها.'
    page_is_fine || fail 'صفحة الويب ميل لم تجب كما كانت بعد التغيير.'
    CHANGED=0

    # For the day FastPanel replaces the plugins folder.
    cp "$WORK/settings" "$BACKUPS/config.inc.php"
    chmod 600 "$BACKUPS/config.inc.php"

    if [ "$COMMAND" = all ]; then
        finish 'الإضافة تعمل لكل من له توقيع منشور في المنصة.' 'من كان داخل بريده يصله التوقيع مع أول صفحة يفتحها.'
    else
        finish "الإضافة تعمل الآن للبريد $TARGET. افتحه واكتب رسالة جديدة لترى التوقيع."
    fi
}

# In one step, and also when the webmail or our own checks do not work: this is the way out.
switch_off() {
    local changed=1
    check_server
    ! read_page || TITLE="$PAGE_TITLE"

    if [ -z "$TITLE" ] || ! find_php; then
        for PHP in /usr/bin/php /opt/*/bin/php ''; do
            [ ! -x "$PHP" ] || break
        done
        [ -n "$PHP" ] || fail 'لم أجد PHP على الخادم.'
    fi

    prepare_config off || changed=0
    if [ "$changed" = 0 ]; then
        finish 'الإضافة متوقفة أصلًا.'
        return
    fi
    lint "$WORK/roundcube-config" || fail "ملف إعداد Roundcube فيه خطأ في السطر ${LINT_LINE:-؟}:" "$(readlink -f "$CONFIG")"

    make_backup
    put_config "$WORK/roundcube-config"
    sleep 3

    if read_page; then
        finish 'توقفت الإضافة، والويب ميل يعمل. التواقيع الحالية باقية كما هي.' "لإعادة التوقيع القديم: bash install.sh restore name@example.com"
    else
        say '' >&2
        say 'توقفت الإضافة، لكن صفحة الويب ميل لا تجيب، فالسبب من شيء آخر.' >&2
        say "ملف الإعداد قبل هذا الأمر: $BACKUP" >&2
        exit 1
    fi
}

restore() {
    local state code=0
    [ "$TARGET" = --all ] || need_mailbox
    check_server
    read_page || fail 'صفحة الويب ميل لا تجيب الآن، فلا أستطيع معرفة نسخة PHP التي تشغّلها.'
    TITLE="$PAGE_TITLE"
    find_php || fail "$PHP_HELP"
    [ -f "$PLUGIN/bin/restore.php" ] || fail 'مجلد الإضافة غير موجود، وفيه أمر الاستعادة. أعد التثبيت أولًا:' 'bash install.sh trial name@example.com'

    state="$(helper state "$RC" "${TARGET#--all}" 2> /dev/null)" || fail 'لم أستطع قراءة حالة الإضافة.'
    if [ "$TARGET" = --all ] && [ "$(head -1 <<< "$state")" != off ]; then
        fail 'الإضافة ما زالت تعمل، وستعيد توقيع المنصة. أوقفها أولًا:' 'bash install.sh off'
    elif [ "$(head -1 <<< "$state")" = covers ]; then
        [[ " $(sed -n 2p <<< "$state") " != *' * '* ]] || fail 'الإضافة تعمل للجميع، وستعيد توقيع المنصة لهذا البريد. أوقفها أولًا:' 'bash install.sh off'
        find_settings || fail 'لم أستطع قراءة إعداد الإضافة.'
        printf '%s' "$SECRET" | helper settings remove "$TARGET" "$WORK/old/config.inc.php" "$ENDPOINT" > "$WORK/settings"
        lint "$WORK/settings" || fail 'إعداد الإضافة الجديد غير صالح.'
    fi

    make_backup tables

    if [ -s "$WORK/settings" ]; then
        CHANGED=1
        put_plugin
        page_is_fine || fail 'صفحة الويب ميل لم تجب كما كانت بعد التغيير.'
        CHANGED=0
        cp "$WORK/settings" "$BACKUPS/config.inc.php"
        say "لم تعد الإضافة تعمل للبريد $TARGET."
    fi

    if [ "$TARGET" = --all ]; then
        as_web "$PLUGIN/bin/restore.php" --all || code=$?
    else
        as_web "$PLUGIN/bin/restore.php" --user="$TARGET" || code=$?
    fi

    [ "$code" = 0 ] || { trap - ERR; say '' >&2; say '=== لم يكتمل ===' >&2; say "اقرأ السطور أعلاه. النسخة الاحتياطية: $BACKUP" >&2; exit 1; }
    finish 'عاد الاسم والتوقيع القديمان.'
}

status() {
    local state only log code=0
    check_server
    if read_page; then say 'صفحة الويب ميل تعمل.'; else say 'صفحة الويب ميل لا تجيب كما يجب.'; fi
    find_php || fail "$PHP_HELP"

    [ -f "$PLUGIN/$NAME.php" ] || say 'مجلد الإضافة غير موجود.'
    state="$(helper state "$RC" '' 2> /dev/null)" || fail 'لم أستطع قراءة حالة الإضافة: في إعدادها أو إعداد Roundcube خطأ.'
    only="$(sed -n 2p <<< "$state")"

    if [ "$(head -1 <<< "$state")" = off ]; then
        say 'الإضافة متوقفة.'
    elif [ "$only" = '*' ]; then
        say 'الإضافة تعمل للجميع.'
    else
        say "الإضافة تعمل لهذه العناوين فقط: ${only:-لا أحد}"
    fi

    if find_settings; then
        only="${only%% *}"
        [[ "$only" == *@* ]] || only='check@example.com'
        COMMAND=all
        check_platform "$only" || code=$?
        [ "$code" = 0 ] || say 'المنصة ترفض السر المحفوظ هنا (401).'
    fi

    log="$(sed -n 3p <<< "$state")"
    if [ -f "$log" ] && grep -q "$NAME" "$log"; then
        say 'آخر ما سجّلته الإضافة من أعطال:'
        grep "$NAME" "$log" | tail -1 | cut -c1-300
    else
        say 'لم تسجّل الإضافة أي عطل.'
    fi
    finish
}

case "$COMMAND" in
    trial | add | all) install ;;
    off) switch_off ;;
    status) status ;;
    restore) restore ;;
    *)
        trap - ERR
        say 'الأوامر:'
        say '  bash install.sh trial name@example.com      لبريد واحد فقط'
        say '  bash install.sh add name@example.com        بريد آخر'
        say '  bash install.sh all                         للجميع'
        say '  bash install.sh off                         إيقاف الإضافة'
        say '  bash install.sh status                      الحالة، دون أي تغيير'
        say '  bash install.sh restore name@example.com    إعادة التوقيع القديم (أو --all)'
        exit 1 ;;
esac
