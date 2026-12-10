# parcelable — start here (all agents)

This file is the one source of rules for agents in this repo (Claude Code, Cursor, Grok, Codex).
`parcelable` is a Laravel package. It creates parcels with the carriers and reads their tracking status.
The Gramodesky e-shop (`ondrejsanetrnik/gramodesky`) uses it, and a different company uses it too. Read the rules of Gramodesky: its `AGENTS.md` applies here.

## Other users of the package

- A different company uses this package. You cannot see its code, so you cannot find its callers with grep.
- Keep each public part compatible: public methods and their parameters, the `Parcelable` trait, `ParcelableContract`, config keys, routes, migrations, the `parcels` table and the carrier classes.
- Do not remove or rename a public part, and do not change what it returns. Add a new method or an optional parameter instead.
- Give each new config key a default value that keeps the old behavior. Gramodesky-only behavior goes behind a config key or in Gramodesky.
- If a change cannot stay compatible, stop and ask the user before you continue.

## Communication with the user

- Talk to the user in Czech. If the user writes in a different language, use that language.
- Keep answers short. Use plain words. Tell what changed for the warehouse or the customer.
- At the end, give one simple step that shows that the change works.

## This repo is public

- Never put customer data in code, comments, commits, PRs or tests: names, e-mails, phones, addresses, tracking numbers, order ids.
- Never commit an API key or a password. Carrier credentials come from `config('parcelable.*')`, and the shop `.env` fills them.

## How a change reaches production

1. Gramodesky installs this package as a git submodule in `packages/parcelable` (Composer path repository).
2. Production runs the commit that Gramodesky pins in `packages/parcelable`. A merge here does not change production.
3. After the merge, open a PR in Gramodesky that moves `packages/parcelable` to the new commit. Then deploy Gramodesky.
4. The Gramodesky CI (`pr-check.yml`) checks out the newest `master` of this repo, not the pinned commit. A green Gramodesky PR does not prove the pinned version.

## Config

- Gramodesky publishes its own `config/parcelable.php`. This package does not merge its config into it.
- If you add a key to `config/parcelable.php` here, add the same key to `config/parcelable.php` of Gramodesky. If you do not, production gets `null`.
- Do not use `env()` in `src/`. Read `config('parcelable.<key>')`.

## Map

Risk is advice only (the same scale as Gramodesky `AGENTS.md`). ⚠️ marks a step that you cannot undo.

| Part | Risk | ⚠️ | Start |
|---|---|---|---|
| Parcel model, status texts, links to label and tracking | 🟡 | | `src/Parcel.php`, `src/ParcelObserver.php` |
| Trait on the shop `Order` (create a parcel, carrier, tracking number) | 🟡 | ⚠️ | `src/Parcelable.php`, `src/ParcelableContract.php`, `src/CarrierClassResolver.php` |
| Carrier API: create, label, status, cost | 🔴 | ⚠️ | `src/Dpd.php` (953 lines), `src/Balikovna.php` (781 lines), `src/Gls.php` (624 lines), `src/Packeta.php` |
| Allegro and Baselinker parcels | 🟡 | ⚠️ | `src/BaselinkerDeliverable.php`, `src/AllegroOne.php`, `src/DpdAllegro.php`, `src/BalikovnaAukro.php`, `src/calls/UpdateBaselinkerParcelStatuses.php` |
| Hourly status update of open parcels | 🟡 | | `src/ParcelCheckup.php` |
| Last pickup day and tracking history for MCP | 🟢 | | `src/ParcelStoredUntil.php`, `src/ParcelTrackingEvents.php` |
| Carrier ids of Packeta (home delivery, foreign carriers) | 🟢 | | `src/enums/CarrierId.php` |
| Carrier prices and credentials | 🟡 | | `config/parcelable.php` (and the copy in Gramodesky) |
| Label and parcel list routes | 🟢 | | `routes/web.php`, `src/ParcelController.php` |

Traps:
- `CarrierClassResolver` selects the class. A Baselinker order with DPD uses `Dpd` (own CZ contract) or `DpdAllegro` (Allegro courier). Alza always uses `Dpd`.
- Each carrier has its own status map (for example `Gls::STATUS_MAP`, `Gls::STATUS_CODE_MAP`). Map a scan that is not a delivery to `V přepravě`, not to `Doručena`.
- Some carriers send a false "delivered" scan on a return (DPD code 13). `ParcelCheckup` polls such parcels again for a while.
- `ParcelObserver` sends the "parcel returns" e-mail to the customer. Keep its guards: no mail for a cancelled order, for an old parcel or for a hold-expiry scan. One mail for each return cycle. ⚠️
- `ParcelCheckup` selects parcels by `created_at`, not `updated_at`. A poll touches `updated_at`, so an `updated_at` window never ends.
- An unknown carrier status goes to `UnmappedCarrierStatusRecorder` (cache only). The package sends no Slack message for it. The shop sends the digest.
- `ParcelObserver` sends a Slack message through `User::find(1)` if `parcelChange` fails for an order outside CZ. This calls a class of the host app.
- Label routes show names and addresses. Keep them behind `parcelable.route_middleware`.
- Gramodesky runs in Octane worker mode. Do not keep an order or a parcel in a static property.

The Gramodesky side of shipping (statuses, handover, returns) is in `docs/map/e-fulfilment.md` of Gramodesky, section "Shipments, tracking, returns and carriers".

## Test a change

- This repo has no test suite and no own app. Test the change in Gramodesky with real local data.
- Local Gramodesky reads the package from `packages/parcelable` of the everyday checkout. All slots use the same folder.
- That folder is a git submodule. Check out your branch there: `git -C <everyday checkout>/packages/parcelable checkout <branch>`.
  Test in tinker or on the admin parcel page. Then put back the pinned version: `git -C <everyday checkout> submodule update packages/parcelable`.
  Tell the user that the folder changed during the test. `/sync` of Gramodesky does not change the folder while it has uncommitted changes.
- Never create a real parcel with a carrier from a local test. ⚠️ A label creates a real shipment and a cost.
  Use read calls (status, tracking, cost) or a carrier test account.

## Pull requests

- Base branch: `master`. Branch name: `<pr.branch-prefix>/<short-slug>`.
- If `git fetch` or `git push` fails with a login error, use `scripts/git-gh.sh -C <folder>` of the Gramodesky checkout.
- Each PR gets a Claude review (`.github/workflows/claude-code-review.yml`, rules in `.github/claude-review-prompt.md`).
  The label `Auto Merge` merges a clean PR. `Review: Fable` or `Review: Opus` selects the review model.
- Never force push. Do not open a PR if the user does not ask for it.
- After the merge, tell the user that a Gramodesky PR must move `packages/parcelable` (section "How a change reaches production").

## Code style

- Use `#` for permanent comments, not `//`. Write comments in Simplified Technical English (STE). Write fewer, useful comments.
- Give each method a return type and parameter types. A short guard on one line without braces is correct.
- A migration in `database/migrations` must work again after a partial run. Guard each step with `Schema::hasColumn` or `Schema::hasTable`.
- Change only what the task needs. If a carrier API field changes, read the documented contract of that carrier first.
