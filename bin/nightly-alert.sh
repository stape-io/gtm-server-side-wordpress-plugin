#!/usr/bin/env bash
#
# Reports the nightly run (the nightly-alert job of .github/workflows/ci.yml)
# through one GitHub issue: opens it on the first red night, comments on it on
# each further one, and closes it on the first green one.
#
# Reads NEEDS (the job's `needs` context as JSON), RUN_ID, RUN_URL, and what
# the gh CLI needs: GH_TOKEN and GH_REPO.
set -euo pipefail

title='Nightly e2e run is failing'
assignee='pavlo-arabadzhy'

# By author too: anyone can open an issue with this title in a public repository.
issue="$( gh issue list --state open --author 'app/github-actions' --limit 100 --json number,title \
	| jq -r --arg title "$title" 'map( select( .title == $title ) ) | first | .number // empty' )"

red_jobs="$( jq -r 'to_entries[] | select( .value.result != "success" ) | "- `\( .key )`: \( .value.result )"' <<< "$NEEDS" )"

if [[ -z "$red_jobs" ]]; then
	if [[ -n "$issue" ]]; then
		gh issue close "$issue" --comment "The nightly run passes again: $RUN_URL"
	fi
	exit 0
fi

if [[ -n "$issue" ]]; then
	gh issue comment "$issue" --body "Still red: $RUN_URL

$red_jobs"
	exit 0
fi

issue="$( gh issue create --title "$title" --body "The nightly end-to-end run did not pass: $RUN_URL

$red_jobs

It runs on the latest WordPress and WooCommerce, so a new release may have changed something the plugin or its tests rely on. The run's \`playwright-report\` artifact is kept for 7 days. To replay the order of its tests: \`npm run test:e2e -- --shuffle $RUN_ID\`. See Pinned versions in \`tests/e2e/README.md\`.

This issue gets a comment on each further red night and closes itself on the first green one." )"

# Apart from the creation, so an assignee who has left the repository can't stop the alert.
gh issue edit "$issue" --add-assignee "$assignee" || echo "::warning::Could not assign $assignee to $issue"
