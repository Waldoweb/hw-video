# HW Video

A development build of the WooCommerce product video editor. It simulates uploads and processing. The browser uses local files for temporary previews and sends only metadata to WordPress. No video file is stored, transferred to Mux, or shown on the storefront.

## Local setup

Use a disposable WordPress 6.5+ installation with PHP 7.4+ and a compatible WooCommerce release. Install this repository as the `hw-video` plugin folder. Set `WP_ENVIRONMENT_TYPE` to `local` or `development` before activating the plugin. The simulator and its REST endpoints are disabled in other environments.

Open a product in the classic WooCommerce editor as a user with permission to edit the product and upload files. The **Videos** panel defaults to a position just below **Product gallery**. Editors can move it.

1. Enter a product name, then drop or select two video files. Edit the suggested titles during the simulation. A title saves on blur or Enter. Wait for **Saved** before leaving.
2. Open a second product and choose **Use existing video**. Search for a title and select it to share the video. Use the arrows to move videos independently on each product.
3. Rename a shared video and check the title on the other product. **Remove** detaches the video only from the current product. Detached videos remain searchable.

Titles and links save immediately, even on an auto-draft. Leaving the product without publishing does not undo video changes. Only the original tab can preview a selected file. Reopening the editor shows a video icon.

## Storage and permissions

- Private `hw_video` posts hold titles. The provider marker for test records is `_hw_video_provider=simulated`.
- The site-prefixed `hw_video_links` table stores a unique post/video pair and its position. Trash preserves links. Permanent post deletion removes its links. No automatic video deletion runs.
- The editor uses the authenticated WordPress REST API under `hw-video/v1/products/{id}/videos`. Library access is limited to the uploader unless the editor can edit other users' products. Renaming requires edit access to every linked post.
- The in-house updater and release workflow are included. Local and development environments skip the updater. This project has no published release.

## Checks

Run on a disposable local install with WooCommerce and HW Video active. Set `TEST_ADMIN` to the test administrator’s login. The integration script creates temporary records and removes them after the checks.

```sh
wp eval-file wp-content/plugins/hw-video/tests/integration.php --user="$TEST_ADMIN"
node --check wp-content/plugins/hw-video/assets/editor.js
```

## Changelog

### 0.1.0 — 2026-12-29

Initial local foundation with simulated uploads, inline titles, manual sharing, independent ordering and safe detachment. Mux, storefront playback, automatic litter suggestions and remote cleanup remain future work.
