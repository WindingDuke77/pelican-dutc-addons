#!/usr/bin/env bash
# Run after each release's workflow has finished. The Pelican hub takes one plugin per repository, so it reads the theme
# from this repository's hub/dutc-theme branch and each other add-on from its own pelican-<id> repository. The release
# rebuilds the hub/<id> branches; this copies each one to main of its repository (always a fast-forward, as each release
# commits on top of the last). Needs push access to those repositories.
#
#   bash hub-sync.sh
set -euo pipefail

SRC=https://github.com/WindingDuke77/pelican-dutc-addons.git
for id in dutc-files dutc-servers dutc-admin dutc-panel dutc-network dutc-metrics dutc-games dutc-status; do
  git fetch -q "$SRC" "refs/heads/hub/$id"
  git push -q "https://github.com/WindingDuke77/pelican-$id.git" "FETCH_HEAD:refs/heads/main"
  echo "pelican-$id: $(git log -1 --format='%h %s' FETCH_HEAD)"
done
echo "Then press Sync Latest on each add-on's Versions page in the hub, and submit the new version for review."
