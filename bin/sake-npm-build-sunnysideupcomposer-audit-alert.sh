#!/bin/bash

source ~/.nvm/nvm.sh
nvm use node

echo '------------------------------'
echo ' run build'
echo '------------------------------'
vendor/bin/webpack install vendor/sunnysideupcomposer-audit-alert/client
vendor/bin/webpack build vendor/sunnysideupcomposer-audit-alert/client --no-jquery
echo '------------------------------'
