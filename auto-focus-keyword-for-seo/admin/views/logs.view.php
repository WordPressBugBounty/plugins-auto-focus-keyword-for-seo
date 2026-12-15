<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>

<div class="wrap container-fluid afkw-container">
	<div class="afkw-inner-container">
		<?php include __DIR__ . '/inc/top.view.php'; ?>

		<div id="afkw__app" v-cloak>
			<div v-if="errors.length" class="afkw-alert afkw-error" role="alert">
				<div v-for="(message, i) in errors" :key="i">{{ message }}</div>
			</div>
			<?php if ( ! empty( $log_problem ) ) : ?>
				<div class="afkw-alert afkw-error" role="alert">
					<?php if ( 'read' === $log_problem ) : ?>
						<?php echo esc_html__( 'The sync log could not be read. Reload the page before trying again.', 'auto-focus-keyword-for-seo' ); ?>
					<?php else : ?>
						<?php echo esc_html__( 'The sync log contains invalid data. Removal is disabled until the log is repaired.', 'auto-focus-keyword-for-seo' ); ?>
					<?php endif; ?>
				</div>
			<?php else : ?>
			<div v-if="sync_logs && sync_logs.length < 1" class="afkw-segment">
				<p><?php echo esc_html__('No logs available.', 'auto-focus-keyword-for-seo'); ?></p>
			</div>

			<div v-else class="afkw-segment">
				<div class="afkw-alert afkw-note">
					<?php echo esc_html__( 'Delete removes only unchanged keywords written by this plugin. If a value changed or its source cannot be verified, the entry stays here for review.', 'auto-focus-keyword-for-seo' ); ?>
				</div>

				<div class="row middle-xs between-md" style="margin-bottom: 10px;">
					<div class="col-xs-12 col-md-6">
						<h2 class="afkw-title"><?php echo esc_html__('Sync Logs', 'auto-focus-keyword-for-seo'); ?></h2>
					</div>
					<div class="col-xs-12 col-md-4">
						<div class="afkw-stats">
							<?php echo esc_html__('Total number of keywords synced:', 'auto-focus-keyword-for-seo'); ?>
							<strong>{{ sync_logs.length }}</strong>
						</div>
					</div>
				</div>

				<div v-if="deletingProgress" class="afkw-progress-container">
					<div class="afkw-progress del" :style="{width: `${deletingProgress}`+'%'}"></div>
					<div class="afkw-percentage del" :style="{'--afkw-progress': `${deletingProgress}`+'%'}">{{ deletingProgress }}%</div>
				</div>

				<div class="afkw-log-header">
					<label>
						<input type="checkbox" :checked="allSelected" @change="selectAll($event)" :disabled="disabled || !selectableIds.length" />
						<?php echo esc_html__( 'Select all', 'auto-focus-keyword-for-seo' ); ?>
					</label>
					<input class="afkw-input" type="search" v-model="search" :disabled="disabled" aria-label="<?php echo esc_attr__( 'Search', 'auto-focus-keyword-for-seo' ); ?>" placeholder="<?php echo esc_attr__( 'Search', 'auto-focus-keyword-for-seo' ); ?>" />
					<button v-if="ids.length && !stopDeleteBtn" type="button" @click="bulkDeleteLogs()" :disabled="disabled" class="afkw-btn del">
						<?php echo esc_html__( 'Delete Selected Items', 'auto-focus-keyword-for-seo' ); ?>
					</button>
					<button v-if="stopDeleteBtn" type="button" @click="bulkStop()" :disabled="stopFlag" class="afkw-btn del">
						<?php echo esc_html__( 'Stop Deleting Progress', 'auto-focus-keyword-for-seo' ); ?>
					</button>
				</div>

				<div v-for="(item, index) in filteredItems" :key="item.reference + index" class="afkw-log-item">
					<input type="checkbox" :value="item.reference" v-model="ids" :disabled="disabled || !item.removable" :aria-label="item.source + ' ' + item.post_title" />
					<div>
						<a :href="'post.php?post='+item.post_id+'&action=edit'" target="_blank" rel="noopener">{{ item.post_title }}</a>
						<div>{{ item.source }}</div>
						<span v-if="item.date && item.created_at == item.updated_at"><?php echo esc_html__('created at ', 'auto-focus-keyword-for-seo'); ?></span>
						<span v-else-if="item.date"><?php echo esc_html__('updated at ', 'auto-focus-keyword-for-seo'); ?></span>
						{{ item.date }}
					</div>
					<button v-if="item.removable" type="button" class="del" @click="deleteLogItem(item.reference)" :disabled="disabled"><?php echo esc_html__( 'Delete', 'auto-focus-keyword-for-seo' ); ?></button>
					<span v-else><?php echo esc_html__( 'Review only', 'auto-focus-keyword-for-seo' ); ?></span>
				</div>
			</div>
			<?php endif; ?>
		</div>
	</div>
</div>
