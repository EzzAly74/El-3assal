/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Magento_ProductVideo's admin url parser does not know YouTube's `/shorts/`
 * path, so the "New Video" dialog refuses every shorts url a merchant pastes —
 * with one of two alerts depending on whether the url carries a share token:
 *
 *   .../shorts/ID              -> id parses as the literal "shorts"
 *                                 -> "Video not found"
 *   .../shorts/ID?si=...       -> the watch branch runs, finds no `v=`
 *                                 -> "Invalid video url"
 *
 * The mixin rewrites the url into the watch form core already handles, ahead
 * of core's own parse. Nothing in vendor/ is touched (CLAUDE.md section 2).
 */
var config = {
    config: {
        mixins: {
            'Magento_ProductVideo/js/get-video-information': {
                'Spartrak_Catalog/js/video/shorts-url-mixin': true
            }
        }
    }
};
