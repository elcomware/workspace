# Complete first-launch media slot review

The eight-asset review is not the entire website media library. `slot-inventory.json` lists each of the 49 stable slot candidates (including 48 currently required): exact source, hash, size, and intended slot. These files are already tracked under the packaged brand and website asset directories; no demo seeder is needed. The manifest records candidates only, not rights or approval. Check the exact inventory without database access or writes:

```sh
php deploy/production/content-review/check-slot-inventory.php
```

The pending owner review covers branding variants, concept illustrations and film, social images, and the EN/FR/AR resource originals and previews. In particular, confirm rights, permitted uses, and document content before applying or assigning any real media. The eight earlier review assets and this slot inventory are distinct candidate sets; do not assume similar filenames establish approved equivalence. The next operator step must stage only approved exact candidates privately, then publish and assign separately. Do not use demo seeders or automatic repair to publish an unreviewed slot. Launch acceptance requires actual resolved slot URLs and media doctor, in addition to the bilingual content review.
