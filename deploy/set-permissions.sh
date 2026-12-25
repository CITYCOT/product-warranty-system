#!/bin/sh
# Dammaanad Electronics: file permissions after an upload (RC3).
#
# Some upload tools leave files at 0666 (anyone on the server may change them).
# This script sets least-privilege modes on the files of this package only.
# It needs no database, so it works in an SSH session.
#
#   cd /workspace/<unpacked package folder>     (the folder with SHA256SUMS.txt)
#   sh set-permissions.sh            shows what would change; changes nothing
#   sh set-permissions.sh --apply    changes only what the first command showed
#
# What it touches (nothing else; it never follows a symbolic link):
#   - every file listed in SHA256SUMS.txt under private/ or public_html/:  0644
#   - the folders that hold those files, below the two target folders:
#       private folders 0750, public folders 0755
#   - the private folder itself (/workspace/dammaanad):                     0750
#   - config/settings.php, if present:                                       0600
#   - var/ (scheduled-task lock and state), if present:                      0700
#   - product photos in web/uploads/products that others may write:          0644
#     and that folder itself:                                                0755
# Never 0777, never chown, never a recursive change outside these paths.
#
# With --apply it first writes restore-permissions.sh (mode 0600) beside this
# script: "sh restore-permissions.sh" puts back the previous modes.
#
# Other folders: PRIVATE_DIR=/path PUBLIC_DIR=/path sh set-permissions.sh
set -eu

PRIVATE_DIR=${PRIVATE_DIR:-/workspace/dammaanad}
PUBLIC_DIR=${PUBLIC_DIR:-/workspace/public_html}
MANIFEST=SHA256SUMS.txt
RESTORE=restore-permissions.sh
APPLY=0
case "${1:-}" in
    --apply) APPLY=1 ;;
    "") ;;
    *) echo "Usage: sh set-permissions.sh [--apply]" >&2; exit 2 ;;
esac
PRIVATE_DIR=${PRIVATE_DIR%/}
PUBLIC_DIR=${PUBLIC_DIR%/}
if [ ! -f "$MANIFEST" ]; then
    echo "Run this in the unpacked package folder: $MANIFEST was not found here." >&2
    exit 2
fi
if [ ! -d "$PRIVATE_DIR" ] || [ ! -d "$PUBLIC_DIR" ]; then
    echo "Folder not found: $PRIVATE_DIR or $PUBLIC_DIR (set PRIVATE_DIR and PUBLIC_DIR)." >&2
    exit 2
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
: > "$work/want"
: > "$work/plan"
changes=0
correct=0
missing=0

# 1. The wanted mode of every path, one "mode path" line each (few processes:
#    paths are worked out with parameter expansion, not dirname).
sed -n 's/^[0-9a-f]\{64\} [ *]//p' "$MANIFEST" > "$work/listed"
while IFS= read -r rel; do
    case "$rel" in
        *..*) echo "skipped (unexpected path): $rel"; continue ;;
        private/*) base=$PRIVATE_DIR; target="$PRIVATE_DIR/${rel#private/}"; folder=750 ;;
        public_html/*) base=$PUBLIC_DIR; target="$PUBLIC_DIR/${rel#public_html/}"; folder=755 ;;
        *) continue ;;
    esac
    if [ ! -e "$target" ] && [ ! -L "$target" ]; then
        missing=$((missing + 1))
        continue
    fi
    printf '644 %s\n' "$target" >> "$work/want"
    dir=${target%/*}
    while [ "${#dir}" -gt "${#base}" ]; do
        printf '%s %s\n' "$folder" "$dir" >> "$work/want"
        dir=${dir%/*}
    done
done < "$work/listed"
printf '750 %s\n' "$PRIVATE_DIR" >> "$work/want"
if [ -f "$PRIVATE_DIR/config/settings.php" ]; then printf '600 %s\n' "$PRIVATE_DIR/config/settings.php" >> "$work/want"; fi
if [ -d "$PRIVATE_DIR/var" ]; then printf '700 %s\n' "$PRIVATE_DIR/var" >> "$work/want"; fi
photos="$PUBLIC_DIR/web/uploads/products"
if [ -d "$photos" ] && [ ! -L "$photos" ]; then
    printf '755 %s\n' "$photos" >> "$work/want"
    find "$photos" -type f \( -perm -0002 -o -perm -0020 \) | sed 's/^/644 /' >> "$work/want"
fi
sort -u "$work/want" > "$work/wanted"

# 2. Current modes, read in one batch (same order as the wanted list).
cut -d' ' -f2- "$work/wanted" | tr '\n' '\0' | xargs -0 stat -c '%a' > "$work/current"
if [ "$(wc -l < "$work/wanted")" -ne "$(wc -l < "$work/current")" ]; then
    echo "Could not read the mode of every path; nothing was changed." >&2
    exit 1
fi

# 3. Compare.
while read -r wanted path <&3 && read -r current <&4; do
    if [ -L "$path" ]; then
        echo "skipped (symbolic link): $path"
        continue
    fi
    if [ "$current" = "$wanted" ]; then
        correct=$((correct + 1))
        continue
    fi
    case "$path" in
        *"'"*) echo "skipped (quote in name): $path"; continue ;;
    esac
    printf '%s %s %s\n' "$current" "$wanted" "$path" >> "$work/plan"
    changes=$((changes + 1))
done 3< "$work/wanted" 4< "$work/current"

if [ "$changes" -eq 0 ]; then
    echo "Nothing to change: $correct paths already have the right mode ($missing listed files not found on the server)."
    exit 0
fi
while read -r old new path; do
    echo "$old -> $new  $path"
done < "$work/plan"
echo "$changes to change, $correct already right, $missing listed files not found on the server."
if [ "$APPLY" -ne 1 ]; then
    echo "Nothing was changed. Run again with --apply to change these modes."
    exit 0
fi

umask 077
{
    echo "#!/bin/sh"
    echo "# Restores the modes set-permissions.sh changed on $(date -u '+%Y-%m-%d %H:%M UTC')."
    while read -r old new path; do
        case "$old" in
            [0-7][0-7][0-7] | [0-7][0-7][0-7][0-7]) printf "chmod %s '%s'\n" "$old" "$path" ;;
        esac
    done < "$work/plan"
} > "$RESTORE"
chmod 600 "$RESTORE"
for mode in 600 644 700 750 755; do
    sed -n "s/^[^ ]* $mode //p" "$work/plan" > "$work/mode-$mode"
    if [ -s "$work/mode-$mode" ]; then
        tr '\n' '\0' < "$work/mode-$mode" | xargs -0 chmod "$mode"
    fi
done
echo "Done. Previous modes are in $RESTORE (sh $RESTORE puts them back)."
