#!/usr/bin/env sh
set -eu
find app bootstrap config database routes tests lang public -name '*.php' -exec php -l {} \;
php -l artisan
