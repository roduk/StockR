# Security policy

## Supported versions

Security fixes are made for the latest minor release of the current major
version. Upgrade to the newest release before reporting a problem, in case it
is already fixed.

| Version | Supported |
| --- | --- |
| 1.x (latest minor) | Yes |
| Anything older | No |

## Reporting a vulnerability

**Please don't open a public issue, discussion or pull request for a security
problem.**

Email **security@rod.ac** with:

- the StockR version, and whether it was installed from a release or from git
- what the problem is and what an attacker could do with it
- steps to reproduce it, or a proof of concept
- any settings that matter, such as `STOCKR_AUTH=ldap` or the API being on

You can also report privately through GitHub:
[Report a vulnerability](https://github.com/roduk/StockR/security/advisories/new).

## What happens next

- You get a reply within 5 working days confirming the report was received.
- The problem is investigated, and you are kept up to date.
- Once a fix is released, a GitHub security advisory is published and the
  changelog notes the fix. You are credited by name unless you would rather
  not be.

Please give a reasonable amount of time to release a fix before telling
anyone else about the problem.

## Scope

In scope: the StockR application code in this repository.

Out of scope: problems in third-party packages (report those upstream, though
a heads-up is welcome), problems that need an attacker to already hold an
admin account, missing security headers that your own web server should set,
and denial of service through high request volumes.
