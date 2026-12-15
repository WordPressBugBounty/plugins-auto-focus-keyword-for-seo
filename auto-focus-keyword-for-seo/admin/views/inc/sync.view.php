<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>

<div class="afkw-segment" v-cloak>

    <h2><?php echo esc_html__("STEP 2: Sync", "auto-focus-keyword-for-seo"); ?></h2>

    <p v-if="focusKeywordCoverage.supported && !focusKeywordCoverage.unreadable"><?php echo esc_html__("Before adding your Focus Keywords, you should allow the plugin to identify where they are located. A quick “Fetch Items” and ... you're ready to “Sync”", "auto-focus-keyword-for-seo"); ?></p>

    <div v-if="focusKeywordCoverage.unreadable" class="afkw-alert afkw-error" role="alert">
        <?php echo esc_html__( 'Focus keyword coverage could not be read. Reload the page before syncing.', 'auto-focus-keyword-for-seo' ); ?>
    </div>
    <div v-else-if="focusKeywordCoverage.supported" class="afkw-coverage" aria-live="polite">
        <div class="afkw-coverage-header">
            <h3><?php echo esc_html__("Focus keyword coverage", "auto-focus-keyword-for-seo"); ?></h3>
            <span>{{ focusKeywordCoverage.seo_plugin }}</span>
        </div>
        <div class="afkw-coverage-bar" :aria-label="'<?php echo esc_attr__("Focus keyword coverage", "auto-focus-keyword-for-seo"); ?> ' + focusKeywordCoverage.coverage_percent + '%'">
            <span :style="{width: focusKeywordCoverage.coverage_percent + '%'}"></span>
        </div>
        <div class="afkw-coverage-grid">
            <div>
                <strong>{{ focusKeywordCoverage.coverage_percent }}%</strong>
                <span><?php echo esc_html__("Covered", "auto-focus-keyword-for-seo"); ?></span>
            </div>
            <div>
                <strong>{{ focusKeywordCoverage.total }}</strong>
                <span><?php echo esc_html__("Scanned items", "auto-focus-keyword-for-seo"); ?></span>
            </div>
            <div>
                <strong>{{ focusKeywordCoverage.missing }}</strong>
                <span><?php echo esc_html__("Missing focus keyword", "auto-focus-keyword-for-seo"); ?></span>
            </div>
        </div>
    </div>

    <div v-else class="afkw-alert afkw-note">
        <?php echo esc_html__("No supported SEO plugin detected. Activate Yoast SEO, Rank Math, SEOPress, or All in One SEO to calculate focus keyword coverage.", "auto-focus-keyword-for-seo"); ?>
    </div>

    <div v-if="errors.length" class="afkw-alert afkw-error" role="alert">
        <div v-for="(message, i) in errors" :key="i">{{ message }}</div>
    </div>

    <div v-if="focusKeywordCoverage.supported && !focusKeywordCoverage.unreadable && total_items" class="row">

        <div class="col-xs">

            <div class="afkw-alert afkw-info">
                {{ total_items }}  <?php echo esc_html__('published items found without focus keyword(s). Click "Fetch Items" button to get ready for Sync.', "auto-focus-keyword-for-seo"); ?>
            </div>

            <div>
                <button type="submit" @click.prevent="batchFetch()" :class="['afkw-btn bulk', disabled ? 'disabled' : '']" :disabled="disabled">{{ stopFetchBtn ? "<?php echo esc_html__("Fetching...", "auto-focus-keyword-for-seo"); ?>" : "<?php echo esc_html__("Fetch Items", "auto-focus-keyword-for-seo"); ?>"}}</button>

                <button v-if="stopFetchBtn" @click.prevent="bulkStop()" :disabled="stopFlag" class="afkw-btn danger bulk"><?php echo esc_html__( 'Stop', 'auto-focus-keyword-for-seo' ); ?></button>

                <span v-if="syncDate" class="afkw-date"><?php echo esc_html__("Last Synced:", "auto-focus-keyword-for-seo"); ?> {{ syncDate }}</span>
            </div>

            <br />

            <div v-if="fetchingProgress" class="afkw-progress-container">
                <div class="afkw-progress" :style="{width: `${fetchingProgress}`+'%'}"></div>
                <div class="afkw-percentage" :style="{'--afkw-progress': `${fetchingProgress}`+'%'}">{{ fetchingProgress }}%</div>
            </div>

            <div v-if="stopFetchBtn" class="afkw-alert afkw-note" style="padding: 10px; margin-top: 15px"><?php echo esc_html__("Do not close or move from this page. Progress will be cancelled.", "auto-focus-keyword-for-seo"); ?></div>

            <div v-if="sync">

                <div v-if="syncRequired.length > 0" class="afkw-alert afkw-info">
                <?php echo esc_html__("Great. You've", "auto-focus-keyword-for-seo"); ?> {{ syncRequired.length }} <?php
                printf(
                    /* translators: %s: label of the Sync Now button, in bold. */
                    esc_html__( "items in the waiting list below. Modify list (by deleting posts you don't want to sync) and hit that %s button.", "auto-focus-keyword-for-seo" ),
                    '<strong>' . esc_html__( 'SYNC NOW', 'auto-focus-keyword-for-seo' ) . '</strong>'
                );
                ?>
                </div>

                <h2 v-if="syncRequired.length" class="afkw-title"><?php echo esc_html__('Waiting List', 'auto-focus-keyword-for-seo'); ?></h2>
                <div v-if="syncRequired.length" class="afkw-segment" style="padding: 5px 20px; max-height: 150px; overflow: auto; margin-top: 5px;">
                    <ul class="afkw-sync-items">
                        <li v-for="item in syncRequired" :key="item.ID">
                            {{ item.post_title }}
                            <button type="button" @click="deleteItem(item.ID)" :disabled="disabled" :aria-label="item.post_title" class="afkw-btn del danger">&#x2715</button>
                        </li>
                    </ul>
                </div>

                <div v-if="syncRequired.length" style="margin-top: 15px;">
                    <button type="submit" @click.prevent="bulkAdd()" :class="['afkw-btn bulk ', disabled ? 'disabled' : '']" :disabled="disabled">{{ stopStoreBtn ? "<?php echo esc_html__("Processing...", "auto-focus-keyword-for-seo"); ?>" : "<?php echo esc_html__("Sync Now", "auto-focus-keyword-for-seo"); ?>"}}</button>

                    <button v-if="stopStoreBtn" @click.prevent="bulkStop()" :disabled="stopFlag" class="afkw-btn danger bulk"><?php echo esc_html__( 'Stop', 'auto-focus-keyword-for-seo' ); ?></button>
                </div>

                <div v-if="storingProgress" class="afkw-progress-container">
                    <div class="afkw-progress" :style="{width: `${storingProgress}`+'%'}"></div>
                    <div class="afkw-percentage" :style="{'--afkw-progress': `${storingProgress}`+'%'}">{{ storingProgress }}%</div>
                </div>

                <ul class="afkw-log" v-if="logs.length > 0" v-cloak>
                    <li v-for="(log, i) in logs" :key="i">[{{ log.created_at }}] {{ log.data }}</li>
                </ul>
            </div>
            

        </div>

    </div>

    <div v-else-if="focusKeywordCoverage.supported && !focusKeywordCoverage.unreadable">
        <div class="afkw-alert afkw-success">
            <?php echo esc_html__("Great. You've no items without focus keyword(s).", "auto-focus-keyword-for-seo"); ?>
        </div>
    </div>

</div>
