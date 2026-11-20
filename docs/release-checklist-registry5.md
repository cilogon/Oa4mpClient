# Registry 5 release checklist

Work through this list before the subscriber first sees this edition, and
before every Registry 5 release (8.0.0 and later) is tagged on `registry-5`.
Every step runs against the commit to be tagged. Tagging and pushing the tag
stay with the maintainer.

## 1. Check out the commit to tag

Use a separate, detached worktree so nothing in your usual checkout changes:

    cd /path/to/your/Oa4mpClient/checkout
    git fetch upstream
    git worktree add --detach ../Oa4mpClient-release upstream/registry-5
    cd ../Oa4mpClient-release
    git log -1 --oneline

The last command prints the merge of the release pull request (the one that
adds the release's CHANGELOG section).

## 2. Level with main

Every change merged to `main` after 7.0.0 must be recorded in
`docs/catch-up.md` as ported or not applicable; none may be pending.

    php bin/catch-up-check.php upstream/main

A passing run ends with

    PASS: every change on main after 7.0.0 is ported or not applicable.

and exits 0. On `FAIL`, port or record each change it names (through a pull
request to `registry-5`) and start again from step 1. Pull request CI runs
the same check but only reports it, so a green pull request does not mean
this step passes.

If the output lists any change under "Changes to cfg_contract.json", this
edition's contract must match main's. This prints nothing when it does:

    git diff upstream/main HEAD -- cfg_contract.json

## 3. The gate passes

    tests/run.sh

The last line is `==> PASSED: style check, fast suite (N tests), integration
suite (M tests).`

## 4. Release notes

`CHANGELOG.md` has a section for the version with today's date, in place of
"Unreleased".

## 5. Tag (maintainer)

From the release worktree, tag the commit checked out in step 1 and push the
tag to the canonical repository:

    git tag -a 8.0.0 -m "Release 8.0.0"
    git push upstream 8.0.0

Expect `* [new tag]         8.0.0 -> 8.0.0`. Then remove the worktree:

    cd /path/to/your/Oa4mpClient/checkout
    git worktree remove ../Oa4mpClient-release
