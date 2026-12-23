# Stage launch slot candidates privately

Use separate, explicitly approved staging and production targets. This operation creates private review media only; it does not assign any slot, grant public rights or publish an asset.

1. Prepare the empty bilingual website and normal media libraries using the first-run procedure. Verify exact organisation and editor membership.
2. Preview and stage the earlier eight launch assets first, under their own approved manifest. The film poster has exactly the same bytes in both inventories; the slot intake reuses only that exact previously reviewed private record. It refuses other existing byte matches instead of moving or overwriting them.
3. Verify the complete slot inventory with `php deploy/production/content-review/check-slot-inventory.php`. Review the candidate paths, roles and hashes in `slot-inventory.json`.
4. Preview the private slot intake:

```sh
php artisan workspace:review-launch-slots <editor-membership-id>
```

The output reports the exact inventory SHA256 and counts, with no data or storage writes. A clean target with the earlier eight private items has 48 new candidate slots and one reused prior poster. With the owner's approval of private intake on the named target, append `--apply-private --manifest-sha=<verified-inventory-sha256>` and, for production writes, also `--confirm`. Repeating that exact operation leaves existing candidates unchanged. A previously assigned slot, changed record or original, or conflicting existing asset requires editorial review. No automatic repair or overwriting occurs. A partial failed intake can be retried with the same approved inventory and records.

5. Open the Launch slot review folders in Brand and Website. Review each asset's content, intended usage, rights and exact version. The earlier hero poster may remain in its separate earlier review folder. Publish and assign only approved exact versions using the editor's normal controls. The media doctor must pass after actual approved assignments and storage configuration; confirm each public URL, images, film and downloadable originals/preview in the populated site. Keep the staging review snapshot and explicit owner approval before production switch.

No production execution has been performed. The first-run command must not be used to bypass rights review; this is preparation for that owner-approved decision.
