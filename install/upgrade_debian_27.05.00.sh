#!/bin/sh
if [ -z "$1" ]
  then
    echo "Please provide the server name to update as the first argument."
    exit 1
fi

# Replace the installed logrotate rules, the mailbox rule in the old file never worked.
# A server where the file was removed manages its own rules, so leave it alone.
if [ -f /etc/logrotate.d/aspen_discovery ]; then
  echo "Updating logrotate rules"
  cp logrotate-debian.conf /etc/logrotate.d/aspen_discovery
fi
