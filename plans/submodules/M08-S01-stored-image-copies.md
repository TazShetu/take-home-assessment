# M08-S01 Stored image copies (optional, 30 min)

**Decisions** [D14](../OPEN_DECISIONS.md#d14--images-after-the-url-expires).

## Work

1. Migration: add nullable `generations.image_path`. After the transition into `succeeded`, dispatch `StoreGenerationImage`. It downloads `image_url` only from the `pixelforge.promptedit.dev` host, with a 20 s timeout, `image/png` only and a 10 MB maximum, then stores `generations/{uuid}.png` and sets `image_path`.
2. Disk: `public`, locally and on the shared host. Run `storage:link` from a one-off cron job (D21). If the host blocks symlinks, root the disk inside `public/` instead.
3. History prefers the stored copy, then the live URL before expiry, then the placeholder.
4. Tests: successful copy, wrong host refused, failed download keeps the URL fallback.
