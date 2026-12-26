<!--
If this change fixes a security hole that's already in the plugin, or you found one while working on it,
don't open a public PR for it or describe it anywhere in one. Report it privately:
https://github.com/donnchawp/photo-competition-manager/security/advisories/new
-->

Fixes #

<!-- Add the issue number, or delete the line above if there's no issue. -->

## What changed

<!-- What was wrong or missing, and what this PR does about it. Add screenshots if a screen changes. -->

## What the review found

<!--
Review the whole branch before you open the PR. See "Review Before You Open a PR" in AGENTS.md.
Say how you reviewed it, what it found and what you fixed. If it found nothing, say so.
Say which parts of the diff you didn't read yourself, if any. Look closely at anything that touches
permissions, members' data, database upgrades, or deleting things.
-->

## How I tested it

<!-- On a running site: what you did, what happened before the change, and what happens now. Automated tests alone aren't enough. If the change can't affect a running site (only docs, CI or tests), say so. -->

## Checklist

- [ ] I simplified the change, then reviewed the whole branch and checked its security. Only minor findings are left.
- [ ] I tried it on a running site, as described above, or it can't affect one.
- [ ] `make check` passes.
- [ ] I understand what this change does and why, and I've looked closely at the risky parts. I can answer questions about it.
