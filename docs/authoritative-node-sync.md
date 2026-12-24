# Authoritative V2 node synchronization

Use this procedure for the V2 cutover. The ordinary [incremental procedure](incremental-sync.md) preserves local edits and reports deletions. The explicit `--mirror` policy makes V2 authoritative for the current mapped fields, publication and source translations. It removes extra non-default translations on update. Default-language conflicts, identity conflicts and unsupported data remain blocked. Neither policy runs automatically from cron.

## Inventory and scope

Run `drush labdoo-delta:mirror-audit all` for a read-only inventory. The report separates wiki nodes, the nine node mappings, unmapped bundles and comments. The Action NID intersection includes unpublished records. Matching numbers alone do not prove that the content corresponds.

| V2 content | Destination and verification |
| --- | --- |
| `action` | `action` under the exact V2 NID, with a verified identity and equal mapped fields |
| `laptop` | `dootronic` with verified references. Correct missing or invalid S3 schools in V2 first, then replan |
| `hub`, `edoovillage`, `dootrip`, `labdoo_story`, `team` | Same bundle, comparing the current source translation family and mapped fields |
| `team_page`, `team_task` | `team_post`, `task_team` respectively |
| `book`, `mini_wiki_page` | Excluded. Never pass wiki content to the importer or pruner |

A regenerated Action cannot stand in for a V2 Action. Equal titles, coordinates, actors or timestamps never authorize adoption. If another node holds the NID, stop that item and review the occupant and references. Never allocate an alternate NID, move the occupant or merge separate Action NIDs into one translated node. This supersedes the alternate-ID proposal in the [historical review](actions-replacement-review.md), including #232258. Recheck all IDs against the current databases.

## Import and verify

1. Confirm the V2 read-only connection and the V3 Drupal root and database. Test on an isolated copy. Before any live content write, verify a restorable database and files backup, freeze V2 or use a consistent complete snapshot, put V3 in maintenance and stop other writers, cron and workers. A token cannot establish that the source database is complete.
2. Run the coverage inventory. Synchronize prerequisite accounts and files. Resolve school, hub, team and device dependencies before dependent posts, trips and Actions. Use the existing explicit dependency staging and gallery steps only when required. An incomplete staged node cannot pass the audit. Use `labdoo-delta:apply RUN_ID --mirror --only-staged` to apply the staged owner operations before processing other changes in the same manifest.
3. Review the Action data conversion and prepare the scoped field configuration. Historical Actions with V2 location placeholders (0,0 or 180,360) keep an empty location in V3. The manifest preserves the original placeholder and any deleted reference IDs. Links to deleted entities and links to the wrong V2 node type are empty. The manifest keeps their source IDs. A deleted author is represented by the anonymous account. Existing source references still require a verified destination. Other invalid coordinates and address components disallowed by V3 need review.
4. Deploy the reviewed code and apply the scoped Action location configuration before the Action preview and import. Verify the active field setting is optional.
5. Use the same policy for each resume and apply. A changed mapping or policy requires a new plan. Review the manifest before applying. Resolve conflicts and unsupported fields at their source. Repeat bounded commands until the inventory and apply finish, checking status after each call.

```sh
drush labdoo-delta:mirror-audit all
drush labdoo-delta:preview action --mirror
drush labdoo-delta:plan action --mirror --max-items=5000
drush labdoo-delta:plan action --mirror --run=RUN_ID --max-items=5000
drush labdoo-delta:items RUN_ID --operation=conflict
drush labdoo-delta:items RUN_ID --operation=unsupported
drush labdoo-delta:apply RUN_ID --mirror --max-items=500
drush labdoo-delta:status RUN_ID
drush labdoo-delta:mirror-audit action
```

The importer temporarily permits regenerated extras alongside the originals. Keep V3 closed to users during this interval. A completed manifest alone does not establish parity. If an unchanged Action is blocked by a dependency, resolve the dependency and run `labdoo-delta:recheck-action RUN_ID NID`. The recheck changes only the manifest item. Use `labdoo-delta:apply RUN_ID --mirror --only-nid=NID` for a scoped import. The type audit recomputes every source projection and scans the destination independently, including untracked test content. It withholds deletion when the source is empty, the projection is incomplete, a candidate cannot be loaded, an identity is ambiguous, a source NID still exists under any type, or a selected node has incoming node references or comments. Review links embedded in text and external references separately.

## Prepare Actions while the current history stays visible

An existing, complete create-only Action mirror manifest can be processed while the portal stays open. Use the same manifest ID on every call.

```sh
drush labdoo-delta:apply RUN_ID --mirror --stage-actions --max-items=500
drush labdoo-delta:status RUN_ID
```

Preparation creates each Action unpublished under its exact V2 NID. It verifies the mapped fields after each save and records the intended V2 publication, destination UUID and fingerprint against that item. An ordinary Action apply cannot take over a preparing run. Historic UK country codes are represented as GB. Blank cities stay blank. When the source has no recognized country, the original address components are retained in the manifest and the structured address remains empty. Existing published Actions remain available. No existing Actions are removed during preparation.

A `prepared` manifest is ready for cutover review. Compare the prepared nodes again against a consistent V2 snapshot, resolve any drift and review the release and rollback sequence before changing publication. The staging command does not release prepared Actions or remove regenerated ones.

## Reviewed removal

Review `selected_nids`, `blocked_nids`, `extra_nodes` and the backup before removal. A positive limit selects the highest extra NIDs first. Zero includes all extra nodes in the selected bundle. The default audit is read-only. Only a single supported type can be pruned. Supply the token returned by the same scope and limit.

```sh
drush labdoo-delta:mirror-audit action --limit=500
drush labdoo-delta:mirror-audit action --limit=500 --prune=REVIEWED_SHA256
drush labdoo-delta:mirror-audit action
```

Pruning permanently deletes the selected nodes and their revisions through Drupal. It rechecks the full review under the incremental writer lock and revalidates each transaction of up to 100 nodes. Only the deleted targets' tracking and baseline rows are retired. Prior transactions stay committed on interruption. Re-audit and review a new token to continue. Restore the backup to undo committed deletions.

Require a fresh `aligned: true` for every mapped type, zero Action NIDs exclusive to either side, and no blocked or incomplete items. Run the existing derived-data finalization and check publication, links, search, galleries and queue results before reopening. The source must remain stable throughout the final checks.

## Work outside the nine mappings

These are separate migration requirements. The inventory never declares portal-wide parity or deletes unmatched bundles by name.

| Source content | Required migration and acceptance check |
| --- | --- |
| `node_gallery_gallery`, `node_gallery_item` | Resolve reciprocal owner links, then verify every gallery, image order, alt text and file digest. The existing dependency importer handles missing owner galleries. Existing divergent albums still need reconciliation. |
| `page`, `private_page`, `superhub_page` | Define destination bundles and access policies, migrate translations and aliases, and verify restricted pages remain restricted before retiring V3 test pages. |
| `event`, `gic`, `drupal_wall` | Define destination entities, owners, relationships, date semantics and visibility. Compare source identities and content after import. |
| `labdoo_slide`, `slider_page`, `simplenews` | Map placement, media, languages and publication. Migrate historical newsletters without sending mail. |
| Comments, including team comments | Map authors, parent nodes, threads and publication. Compare comment identities after the parent import. |
| Additional unmapped bundles and non-node data | Review every new inventory entry. Verify accounts, file bytes, aliases and other separately managed data independently. |

Current mapped content equality does not certify historical revision equality, binary file equality or V3-only fields outside the mapping.
