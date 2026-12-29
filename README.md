# HW Video

Upload video directly from the classic WooCommerce product editor to Mux, edit titles during upload and reuse the same clip across products. The editor includes a Mux thumbnail and inline preview. The storefront shows a responsive player and leaves existing embeds in place.

## Connect Mux

Install this directory as the `hw-video` plugin on WordPress 6.5+ with PHP 7.4+ and a compatible WooCommerce version. Activate WooCommerce and HW Video.

1. In [Mux Access Tokens](https://dashboard.mux.com/settings/access-tokens), create a token for the intended environment. Enable Mux Video Read and Write only.
2. Open **WooCommerce → HW Video → Mux Connection**. Choose **Connect Mux**, enter the Access Token ID and Token Secret, click **Test Credentials**, verify the environment and select **Save Credentials**. The page checks the active token with [Mux](https://www.mux.com/docs/api-reference/system/utilities/get-whoami) when opened. **Test Connection** repeats the check without creating an upload.
3. Confirm the Videos panel says **Mux test mode**. A test upload creates a real, public, watermarked Mux asset. Mux limits it to 10 seconds and deletes it after 24 hours. Expired entries can be detached and are excluded from library searches.
4. For permanent, potentially billable uploads, open **WooCommerce → HW Video**, uncheck **Test mode** and click **Save Changes**. Reopen any product editors that were already open. Only use this with the intended Mux environment. Playback is public to anyone with the link, even for draft products. Only upload public material and keep personal information out of titles.

Test mode defaults to on. Switching modes changes the active library and the clips shown on product pages. It does not convert or delete clips. Returning to test mode disables automatic cleanup. Permanent uploads must be enabled again if the site URL changes. A server-defined `HW_VIDEO_MUX_TEST` overrides the checkbox and locks it to the configured mode. Remove that constant to manage the mode from WordPress.

Without credentials the simulator is available only in WordPress environments marked `local` or `development`. Incomplete credentials disable the panel. The simulator, test assets and permanent assets have separate library views. Keep a site's Mux environment consistent when rotating tokens.

### Manual sync

If you delete a video in Mux, go to **WooCommerce → HW Video → Mux Connection → Sync with Mux**. Keep the settings page open until the check finishes. The button checks public playback links in the active library, including clips uploaded with older credentials. It does not import assets or make changes in Mux.

When Mux reports an invalid playback ID, HW Video hides that clip on all product pages, in library searches and in litter suggestions. The editor keeps an **Unavailable on Mux** entry with a **Remove** action for each linked product. A later sync restores playback in its original position wherever the clip is still attached if the link works again. Inconclusive responses leave the current state unchanged and count as skipped.

### Replacing credentials

Administrators can select **Replace Credentials** and test the new token before saving. For a rotation, create the new token in the same Mux environment, verify the saved connection and then revoke the old token in Mux. Changing environments requires confirmation when the site has existing Mux video records. Existing public playback links can continue to work, but the new environment cannot manage the old assets. Switching environments does not migrate videos or change test mode.

WordPress saves the replacement pair encrypted with PHP Sodium using the site's authentication keys, home URL and blog ID. Saving requires HTTPS. The saved secret is never sent back to the browser. Changing `AUTH_KEY`, `AUTH_SALT`, the home URL or the blog ID can require re-entering the token.

An encrypted replacement takes precedence over the server configuration. Without a replacement, HW Video uses `HW_VIDEO_MUX_TOKEN_ID` and `HW_VIDEO_MUX_TOKEN_SECRET` in private WordPress configuration or the `MUX_TOKEN_ID` and `MUX_TOKEN_SECRET` environment variables. Saving credentials leaves these server values untouched. If an encrypted pair cannot be read, reconnect in the settings screen. To deliberately return to server credentials, verify those values first and remove the override with `wp option delete hw_video_connection`.

## Editor workflow

Open a product with permission to edit it and upload files. The **Videos** panel defaults to the position below **Product gallery**.

- Drop or select multiple videos before or after entering the product name. On an unnamed product, the suggestions start as `Video 1`, `Video 2` and so on. Entering `Bella` updates them to `Bella`, `Bella 2` and so on without saving the product. The original number stays with the clip when you reorder.
- Editing a video title yourself stops automatic updates for that clip. Leave the field or press Enter to save. Sharing or detaching a clip also stops automatic naming. Older videos keep their current titles. Video changes save separately from the product, including on auto-drafts.
- Stay on the page while uploading. After processing starts, the editor checks progress and WP-Cron can finish synchronization in the background. Click a ready thumbnail to preview the video.
- UpChunk retries interrupted chunks. **Retry** can restart an interrupted transfer while the tab still holds the file. After closing the tab, check the status, then remove an incomplete entry and reselect the file if needed.
- Choose **Use existing video** on a second product to share a ready clip. Ordering is independent per product. Renaming affects every use and requires edit access to each linked post. **Remove** detaches only from the current product.

## Litter videos

In **WooCommerce → HW Video**, administrators can change the product meta keys used for mother and birthday. The defaults are `mother` and `birthday`. Use the ACF field name, not the label or field key. Ordinary saved product meta works without ACF. The classic editor also reads unsaved top-level ACF fields.

- Mother can be a single post ID, a single-item relationship or an exact text value. Prefer an ID when two mothers might share a name. Dates must be valid `YYYYMMDD` (ACF date picker storage) or `YYYY-MM-DD`. Missing or ambiguous values disable matching.
- Once the mother and birthday are set, check **Litter video** on a ready clip. It saves immediately and suggests the clip to future matches, even if this is the first puppy.
- Automatically named clips become **Bella’s Cavachon Litter**, **Bella’s Cavachon Litter (2)** and so on. Mux adds the birthday, for example **Bella’s Cavachon Litter – 2026-11-01**. Unchecking restores the original automatic title. A manual edit takes precedence in both directions.
- Set **Litter video title** in the plugin settings using `{mother}`, `{breed}` and `{birthday}`. The format applies when marking a clip. The mother’s name excludes a suffix like “the Bichon”. Breed uses the puppy’s selected WooCommerce category or the default product category when none is selected. If multiple unrelated categories are selected, the breed is omitted. Matching still uses only mother and birthday.
- Matching puppies appear below the checkbox. Select the ones you want and choose **Share with selected**. Already linked puppies are checked and disabled. Each puppy keeps its own video order.
- On another matching puppy, choose a title under **Videos from this litter** to attach it. Unchecking **Litter video** stops suggestions for the whole litter and keeps existing links. If the mother or birthday was wrong, uncheck the box before changing the litter details.
- **Use existing video** remains available for manual reuse regardless of litter fields.

## Optional automatic cleanup

Cleanup starts **off**. In permanent Mux mode, an administrator can turn it on in **WooCommerce → HW Video**. Enable it only for assets used exclusively through HW Video on this site. The plugin cannot detect a manually copied playback link, an external embed or another site's use of the same Mux account.

- Permanently deleting the last linked post starts a 24-hour grace period for a ready permanent asset uploaded by this site with version 0.4.0 or later. WP-Cron runs the job on or after its due time. Reusing the video cancels the job. Turning cleanup off invalidates outstanding jobs.
- Trash retains links. Removing a clip from the editor, discarding an auto-draft or enabling cleanup never initiates a library sweep. Keep library-only clips, incomplete or failed uploads, simulations, test assets and records without a verified site of origin for manual review. Mux handles test asset expiration separately.
- Before a [permanent Mux deletion](https://www.mux.com/docs/api-reference/video/assets/delete-asset), the job checks the site, current cleanup policy, all post types and Trash, duplicate asset or playback records, and the originating [Mux direct upload](https://www.mux.com/docs/api-reference/video/direct-uploads/get-direct-upload). A per-video database lock prevents attachment during deletion. A failed check preserves the asset. The local record is removed only after Mux confirms deletion. Requests that fail are retried up to three times at hourly intervals.

## Storefront and Oxygen

On a single product page HW Video uses the WooCommerce `woocommerce_after_single_product_summary` hook. With one playable clip it shows the player and title. With several, the first clip in product order loads and labeled thumbnails select the others. The gallery is hidden for empty products, simulations, failed or unfinished uploads and expired test clips. Playback uses the stored public playback ID. There are no Mux management API requests on storefront visits.

In an Oxygen product template, place **[hw_video]** in a Shortcode element where the player should appear. On another page use `[hw_video product_id="123"]` with the product's WordPress ID. Product descriptions and short descriptions that include the shortcode take precedence over the automatic placement. For a custom template that also runs the WooCommerce hook, disable the default placement to guarantee exact positioning.

```php
add_filter( 'hw_video_auto_display', '__return_false' );
```

The gallery fits its container up to 880px wide. Override `figure.hw-video-gallery` in the theme to change its maximum width. The player works alongside Vimeo embeds. No Vimeo data is migrated or removed.

## Implementation

The authenticated WordPress REST API lives under `hw-video/v1/products/{id}/videos`. WordPress requests a short-lived [direct upload URL](https://www.mux.com/docs/api-reference/video/direct-uploads/create-direct-upload) using the configured admin origin. Bundled [UpChunk 3.5.0](https://github.com/muxinc/upchunk) sends the file from the browser to Mux. WordPress keeps the upload, asset and playback identifiers and the site of origin. Background checks retry for up to six hours. Reopening a product also checks unfinished transfers. No webhook is required.

Private `hw_video` posts hold titles. The site-prefixed `hw_video_links` table stores each post/video pair and its position. Trash preserves links. Permanent post deletion removes its links. Local and development environments skip the in-house updater.

## Checks

Run on a disposable local installation with WooCommerce and HW Video active. Leave credential constants unset. Set `TEST_ADMIN` to a local test administrator's login. Set `WP_HTTP_BLOCK_EXTERNAL` to true on the disposable install for the cleanup test. The Mux tests require dummy tokens and intercept API requests. No test contacts a real Mux account.

```sh
MUX_TOKEN_ID= MUX_TOKEN_SECRET= wp eval-file wp-content/plugins/hw-video/tests/integration.php --user="$TEST_ADMIN"
MUX_TOKEN_ID=fixture-id MUX_TOKEN_SECRET=fixture-secret wp eval-file wp-content/plugins/hw-video/tests/mux.php --user="$TEST_ADMIN"
MUX_TOKEN_ID=fixture-id MUX_TOKEN_SECRET=fixture-secret wp eval-file wp-content/plugins/hw-video/tests/sync.php --user="$TEST_ADMIN"
MUX_TOKEN_ID=fixture-id MUX_TOKEN_SECRET=fixture-secret wp eval-file wp-content/plugins/hw-video/tests/mode.php --user="$TEST_ADMIN"
wp eval-file wp-content/plugins/hw-video/tests/connection.php --user="$TEST_ADMIN"
MUX_TOKEN_ID= MUX_TOKEN_SECRET= wp eval-file wp-content/plugins/hw-video/tests/litter.php --user="$TEST_ADMIN"
MUX_TOKEN_ID=fixture-id MUX_TOKEN_SECRET=fixture-secret wp eval-file wp-content/plugins/hw-video/tests/cleanup.php --user="$TEST_ADMIN"
node --check wp-content/plugins/hw-video/assets/litter.js
node --check wp-content/plugins/hw-video/assets/settings.js
node --check wp-content/plugins/hw-video/assets/editor.js
node --check wp-content/plugins/hw-video/assets/mux.js
node --check wp-content/plugins/hw-video/assets/player.js
```

## Changelog

### 0.4.10 — 2026-12-29

Removed the dark line below the main player and prevented theme image styles from creating dark corners on video thumbnails.

### 0.4.9 — 2026-12-29

Added **Sync with Mux** to check playback manually, hide unavailable videos across products and restore clips when their public links work again.

### 0.4.8 — 2026-12-29

Removed the single-product usage label from all video rows.

### 0.4.7 — 2026-12-29

Show “Used on this product” only for litter videos attached to one puppy.

### 0.4.6 — 2026-12-29

Added configurable automatic litter titles with the mother’s name, puppy breed, clip numbering and birthday in Mux. Manual titles are preserved.

### 0.4.5 — 2026-12-29

Replaced the separate sharing and suggestion actions with a Litter video checkbox that reveals matching puppies and enables future suggestions.

### 0.4.4 — 2026-12-29

Removed the permanent upload notice from the product editor’s Videos panel.

### 0.4.3 — 2026-12-29

Added Mux connection status, environment and token verification, encrypted credential replacement and a confirmation step for environment changes with existing videos.

### 0.4.2 — 2026-12-29

Added a Test mode checkbox under WooCommerce → HW Video. Product editors opened in test mode cannot start permanent uploads after a mode change.

### 0.4.1 — 2026-12-29

Added a Settings link to the HW Video row on the Plugins screen for administrators.

### 0.4.0 — 2026-12-29

Added explicit litter sharing, suggestions for later puppies, configurable matching fields and optional automatic cleanup after permanent deletion.

### 0.3.0 — 2026-12-29

Added automatic video titles for unsaved products, a responsive storefront gallery, and the `[hw_video]` shortcode for Oxygen and WordPress.

### 0.2.0 — 2026-12-29

Added direct uploads, automatic retries, Mux processing checks, synchronized titles, editor playback and separate test and permanent libraries.

### 0.1.0 — 2026-12-29

Initial local foundation with simulated uploads, inline titles, manual sharing, independent ordering and safe detachment.
