<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>

<div class="misc-pub-section misc-pub-section-last afkw-container"><span id="timestamp">
    <?php wp_nonce_field( 'afkw_metabox', 'afkw_metabox_nonce' ); ?>

    <label class="afkw-label">Disable Auto Focus Keyword</label>
    <label class="afkw-toggle"><input type="checkbox" name="disable_afk" value="disable_afk" <?php
        if ( isset($disable_afk) && !empty($disable_afk) ) { echo  'checked' ;  }
    ?> /> /><span class='afkw-toggle-slider afkw-toggle-round'></span></label>

    <p><?php echo esc_html__( 'This stops automatic sync. Sync Now checks the box only when Sync Logs lists this post for the active SEO plugin. To exclude it every time, save it in the Black List.', 'auto-focus-keyword-for-seo' ); ?></p>

</div>
