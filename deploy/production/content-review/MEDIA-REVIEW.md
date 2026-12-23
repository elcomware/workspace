# L04 · Launch media review

The versioned launch content review manifest lists eight repository-owned source assets. Review the exact files, their rights, intended placements and captions before using them in the published website. This intake is separate from the editorial draft import and from the later, explicitly approved publication.

In an isolated rehearsal with the intended organisation and an active authorised editor, the following command verifies the inventory without creating records:

```sh
php artisan workspace:review-launch-media <editor-membership-id>
```

The command reports the canonical manifest SHA256. Its private intake mode requires that exact fingerprint and explicit confirmation in production:

```sh
php artisan workspace:review-launch-media <editor-membership-id> --apply-private --manifest-sha=<verified-sha256> --confirm
```

The release must include the eight exact source files listed in the manifest. The intake uses only these fixed source paths, verifies size, MIME and SHA256, and creates originals in the organisation's private media library through the existing media services. Raster rendition work is queued privately. Repeating the identical intake does not duplicate originals or jobs. If an existing asset conflicts, stop and review it rather than overwrite or move it. Media rights and placement review are independent of byte verification.

No media is published, no public copy or page attachment is made, and no demo data is installed. Verify the private media library and its rendition worker during staging; publish only explicitly approved assets and draft revisions after the owner's review. The current live website remains untouched.
