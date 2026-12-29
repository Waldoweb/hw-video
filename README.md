# HW Video

Upload video directly from the classic WooCommerce product editor to Mux, edit titles during upload and reuse the same clip across products. The editor includes a Mux thumbnail and inline preview. This build leaves storefront rendering and existing embeds unchanged.

## Connect Mux

Install this directory as the `hw-video` plugin on WordPress 6.5+ with PHP 7.4+ and a compatible WooCommerce version. Activate WooCommerce and HW Video.

1. In [Mux Access Tokens](https://dashboard.mux.com/settings/access-tokens), create a token for the intended environment. Enable Mux Video Read and Write only.
2. Set `MUX_TOKEN_ID` and `MUX_TOKEN_SECRET` in the PHP server environment. Alternatively define `HW_VIDEO_MUX_TOKEN_ID` and `HW_VIDEO_MUX_TOKEN_SECRET` in the site's private WordPress configuration before loading WordPress. Constants override environment variables. Keep both values outside the plugin, browser and repository.
3. Confirm the Videos panel says **Mux test mode**. A test upload creates a real, public, watermarked Mux asset. Mux limits it to 10 seconds and deletes it after 24 hours. Expired entries can be detached and are excluded from library searches.
4. For permanent, potentially billable assets, explicitly set `define( 'HW_VIDEO_MUX_TEST', false );` in the site configuration. Only use this with the intended Mux environment. Playback is public to anyone with the link, even for draft products. Only upload public material and keep personal information out of titles.

Without credentials the simulator is available only in WordPress environments marked `local` or `development`. Incomplete credentials disable the panel. The simulator, test assets and permanent assets have separate library views. Keep a site's Mux environment consistent when rotating tokens.

## Editor workflow

Open a product with permission to edit it and upload files. The **Videos** panel defaults to the position below **Product gallery**.

- Enter a product name and drop or select multiple videos. Adjust titles inline. Blur or press Enter to save. Titles and links save separately from product changes, including on auto-drafts.
- Stay on the page while uploading. After processing starts, the editor checks progress and WP-Cron can finish synchronization in the background. Click a ready thumbnail to preview the video.
- UpChunk retries interrupted chunks. **Retry** can restart an interrupted transfer while the tab still holds the file. After closing the tab, check the status, then remove an incomplete entry and reselect the file if needed.
- Choose **Use existing video** on a second product to share a ready clip. Ordering is independent per product. Renaming affects every use and requires edit access to each linked post. **Remove** detaches only from the current product.

## Implementation

The authenticated WordPress REST API lives under `hw-video/v1/products/{id}/videos`. WordPress requests a short-lived [direct upload URL](https://www.mux.com/docs/api-reference/video/direct-uploads/create-direct-upload) using the configured admin origin. Bundled [UpChunk 3.5.0](https://github.com/muxinc/upchunk) sends the file from the browser to Mux. Only upload, asset and playback identifiers are retained for Mux operations. Background checks retry for up to six hours. Reopening a product also checks unfinished transfers. No webhook is required.

Private `hw_video` posts hold titles. The site-prefixed `hw_video_links` table stores each post/video pair and its position. Trash preserves links. Permanent post deletion removes its links. HW Video never deletes remote assets. Local and development environments skip the in-house updater.

## Checks

Run on a disposable local installation with WooCommerce and HW Video active. Leave credential constants unset. Set `TEST_ADMIN` to a local test administrator's login. The second test intercepts Mux requests using fixtures. Neither script uploads a file.

```sh
MUX_TOKEN_ID= MUX_TOKEN_SECRET= wp eval-file wp-content/plugins/hw-video/tests/integration.php --user="$TEST_ADMIN"
MUX_TOKEN_ID=fixture-id MUX_TOKEN_SECRET=fixture-secret wp eval-file wp-content/plugins/hw-video/tests/mux.php --user="$TEST_ADMIN"
node --check wp-content/plugins/hw-video/assets/editor.js
node --check wp-content/plugins/hw-video/assets/mux.js
```

## Changelog

### 0.2.0 — 2026-12-29

Added direct uploads, automatic retries, Mux processing checks, synchronized titles, editor playback and separate test and permanent libraries.

### 0.1.0 — 2026-12-29

Initial local foundation with simulated uploads, inline titles, manual sharing, independent ordering and safe detachment.
