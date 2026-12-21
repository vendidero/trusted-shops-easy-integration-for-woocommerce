#!/bin/bash

MAIN_PLUGIN_FILE="trusted-shops-easy-integration-for-woocommerce.php"
PACKAGE_JSON_FILE=package.json
PACKAGE_FILE=src/Package.php
COMPOSER_FILE=composer.json

# Version regex (Perl), e.g. 2.2.0, 2.2.0-beta, 2.2.0-beta.2, 2.2.0-rc1
VERSION_REGEX='\d+\.\d+\.\d+(?:-(?:alpha|beta|dev|rc)(?:\.?\d+)?)?'
export VERSION_REGEX

# Allow passing a custom version string - defaults to "next"
SMOOTH_BUMP=false
UPDATE_COMPOSER_VERSION=false
VERSION=''

print_usage() {
  printf "./bump-version.sh [-s] [-c] [-v version_string]\n"
  printf "  -v  The version to set, e.g. 2.2.0 or 2.2.0-beta. Defaults to the next patch version.\n"
  printf "  -s  Smooth mode: Do not change the version in case the files already contain the same or a newer version.\n"
  printf "  -c  Update the version within composer.json too.\n"
}

# Compares two versions (pre-releases are lower than the final version, e.g. 2.2.0-beta < 2.2.0).
# Prints 1 in case $1 > $2, -1 in case $1 < $2 and 0 in case both are equal.
version_compare() {
  perl -e '
    sub parts { my ( $base, $pre ) = split /-/, shift, 2; return ( [ split /\./, $base ], $pre ); }
    my ( $a_base, $a_pre ) = parts( $ARGV[0] );
    my ( $b_base, $b_pre ) = parts( $ARGV[1] );
    for my $i ( 0 .. 2 ) {
      my $cmp = ( $a_base->[$i] // 0 ) <=> ( $b_base->[$i] // 0 );
      if ( $cmp ) { print $cmp; exit; }
    }
    if ( ! defined $a_pre && ! defined $b_pre ) { print 0; }
    elsif ( ! defined $a_pre ) { print 1; }
    elsif ( ! defined $b_pre ) { print -1; }
    else {
      # Compare pre-release identifiers by their name and (optional) number, e.g. beta.2 < beta.10
      my ( $a_name, $a_num ) = $a_pre =~ /^([a-z]+)\.?(\d*)$/i;
      my ( $b_name, $b_num ) = $b_pre =~ /^([a-z]+)\.?(\d*)$/i;
      print( ( $a_name cmp $b_name ) || ( ( $a_num || 0 ) <=> ( $b_num || 0 ) ) );
    }
  ' "$1" "$2"
}

# Reads the full version (including pre-release suffix) from a file
read_version() {
  local file=$1
  local prefix=$2
  perl -ne 'print $1 while /'"$prefix"'('"$VERSION_REGEX"')/sg' "$file" | head -1
}

while getopts 'scv:' flag; do
  case "${flag}" in
    s) SMOOTH_BUMP=true ;;
    c) UPDATE_COMPOSER_VERSION=true ;;
    v) VERSION="${OPTARG}" ;;
    *) print_usage
       exit 1 ;;
  esac
done

if [ "$VERSION" != "" ] && ! echo "$VERSION" | perl -ne 'exit( /^'"$VERSION_REGEX"'$/ ? 0 : 1 )'; then
    echo "Invalid version \"$VERSION\"." >&2
    print_usage
    exit 1
fi

LAST_MAIN_FILE=$(read_version "$MAIN_PLUGIN_FILE" '\s*\*\sVersion:\s')
LATEST=$LAST_MAIN_FILE

if test -f "$PACKAGE_JSON_FILE"; then
    LAST_PACKAGE_JSON=$(read_version "$PACKAGE_JSON_FILE" '\s*"version":\s"')
    if [ "$LAST_PACKAGE_JSON" != "" ] && [ "$(version_compare "$LAST_PACKAGE_JSON" "$LATEST")" == "1" ]; then
        LATEST=$LAST_PACKAGE_JSON
    fi
fi

if test -f "$PACKAGE_FILE"; then
    LAST_PACKAGE=$(read_version "$PACKAGE_FILE" "\\s*const\\sVERSION\\s=\\s'")
    if [ "$LAST_PACKAGE" != "" ] && [ "$(version_compare "$LAST_PACKAGE" "$LATEST")" == "1" ]; then
        LATEST=$LAST_PACKAGE
    fi
fi

if [ "$VERSION" == "" ]; then
    # Default: Bump the patch version, keep a pre-release suffix (e.g. 2.2.0-beta -> 2.2.1-beta)
    LATEST_BASE=$(echo "$LATEST" | perl -ne 'print $1 if /^(\d+\.\d+\.\d+)/')
    LATEST_SUFFIX=$(echo "$LATEST" | perl -ne 'print $1 if /^\d+\.\d+\.\d+(-.+)$/')
    NEW_VERSION="$(echo "$LATEST_BASE" | awk -F. -v OFS=. '{$NF += 1 ; print}')$LATEST_SUFFIX"
elif [ "$SMOOTH_BUMP" == "true" ] && [ "$(version_compare "$VERSION" "$LATEST")" != "1" ]; then
    # Do not touch the version in smooth mode in case the version has already been bumped.
    NEW_VERSION=$LATEST
else
    # Use the version passed exactly as is, e.g. to finalize a pre-release (2.2.0-beta -> 2.2.0)
    NEW_VERSION=$VERSION
fi

export NEW_VERSION

if test -f "$PACKAGE_JSON_FILE"; then
    perl -pe '/^\s*"version":/ and s/($ENV{VERSION_REGEX})/$ENV{NEW_VERSION}/' -i $PACKAGE_JSON_FILE
fi

if test -f "$COMPOSER_FILE" && [ "$UPDATE_COMPOSER_VERSION" == "true" ]; then
    perl -pe '/^\s*"version":/ and s/(".+")/"\"version\": \"$ENV{NEW_VERSION}\""/e' -i $COMPOSER_FILE
fi

if test -f "$PACKAGE_FILE"; then
    perl -pe '/^\s*const\sVERSION\s=\s/ and s/($ENV{VERSION_REGEX})/$ENV{NEW_VERSION}/' -i $PACKAGE_FILE
fi

perl -pe '/^\s*\*\sVersion:/ and s/($ENV{VERSION_REGEX})/$ENV{NEW_VERSION}/' -i $MAIN_PLUGIN_FILE

# Output the new version (plugin header)
read_version "$MAIN_PLUGIN_FILE" '\s*\*\sVersion:\s'
echo
