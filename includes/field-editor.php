<?php
/**
 * Ordered display field picker in the view editor.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

function button_style_controls( $hover = false ) {
	?>
	<div class="tadl-button-settings">
		<?php
		foreach ( button_color_options() as $key => list( $label, $default ) ) :
			if ( str_starts_with( $key, 'button_hover_' ) !== $hover ) {
				continue;
			}
			?>
			<div class="tadl-button-color">
				<label><?php echo esc_html( $label ); ?>
					<input type="text" class="code" data-prop="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $default ); ?>" <?php echo '' !== $default ? 'required' : ''; ?> pattern="#[0-9A-Fa-f]{6}" maxlength="7" title="<?php esc_attr_e( 'Use a six-digit hex color, such as #ffffff.', 'wp-views' ); ?>">
				</label>
				<?php /* translators: %s: button color setting. */ ?>
				<input type="color" data-swatch="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $default ? $default : '#32373c' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Choose %s', 'wp-views' ), $label ) ); ?>">
			</div>
			<?php
		endforeach;
		foreach ( button_number_options() as $key => list( $label, $default, $min, $max ) ) :
			if ( str_starts_with( $key, 'button_hover_' ) !== $hover ) {
				continue;
			}
			?>
			<label><?php echo esc_html( $label ); ?>
				<input type="number" data-prop="<?php echo esc_attr( $key ); ?>" required value="<?php echo esc_attr( $default ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>">
			</label>
		<?php endforeach; ?>
	</div>
	<?php
}

function card_fields_editor( $settings, $catalogs ) {
	$scope   = WP_SOURCE === $settings['source'] ? WP_SOURCE . ':' . $settings['post_type'] : $settings['source'];
	$catalog = $catalogs[ $scope ] ?? array();
	$rows    = view_fields( $settings );
	?>
	<tr id="tadl-view-fields" data-catalogs="<?php echo esc_attr( wp_json_encode( $catalogs ) ); ?>" data-limit="<?php echo esc_attr( MAX_CARD_FIELDS ); ?>">
		<th scope="row" id="tadl-view-fields-heading"><?php esc_html_e( 'Fields', 'wp-views' ); ?></th>
		<td>
			<p class="description"><?php esc_html_e( 'Choose the fields that appear on each item, in display order. Open a field to change its settings.', 'wp-views' ); ?></p>
			<input type="hidden" name="tadl_view_settings[fields_present]" value="1">
			<ol id="tadl-view-fields-list" aria-labelledby="tadl-view-fields-heading">
				<?php foreach ( $rows as $index => $row ) : ?>
					<li data-key="<?php echo esc_attr( $row['key'] ); ?>">
						<?php echo esc_html( $catalog[ $row['key'] ]['label'] ?? $row['key'] ); ?>
						<?php foreach ( $row as $prop => $value ) : ?>
							<input type="hidden" data-prop="<?php echo esc_attr( $prop ); ?>" name="tadl_view_settings[fields][<?php echo esc_attr( $index ); ?>][<?php echo esc_attr( $prop ); ?>]" value="<?php echo esc_attr( $value ); ?>">
						<?php endforeach; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<p id="tadl-view-no-fields"<?php echo $rows ? ' hidden' : ''; ?>><?php esc_html_e( 'No fields selected.', 'wp-views' ); ?></p>
			<noscript><p><?php esc_html_e( 'Turn on JavaScript to add, arrange or format fields.', 'wp-views' ); ?></p></noscript>
			<div class="hide-if-no-js tadl-field-add">
				<label class="screen-reader-text" for="tadl-view-add-field"><?php esc_html_e( 'Field to add', 'wp-views' ); ?></label>
				<select id="tadl-view-add-field" data-prompt="<?php esc_attr_e( 'Choose a field…', 'wp-views' ); ?>" data-core="<?php esc_attr_e( 'Item fields', 'wp-views' ); ?>" data-tax="<?php esc_attr_e( 'Taxonomies', 'wp-views' ); ?>" data-meta="<?php esc_attr_e( 'Custom fields', 'wp-views' ); ?>" data-source="<?php esc_attr_e( 'Source fields', 'wp-views' ); ?>"></select>
				<button type="button" class="button" id="tadl-view-add-field-button"><?php esc_html_e( 'Add field', 'wp-views' ); ?></button>
			</div>
			<p class="description" role="status" id="tadl-view-field-status"
				data-added="<?php /* translators: %s: field name. */ esc_attr_e( 'Added %s.', 'wp-views' ); ?>"
				data-removed="<?php /* translators: %s: field name. */ esc_attr_e( 'Removed %s.', 'wp-views' ); ?>"
				data-moved="<?php /* translators: 1: field name, 2: position in the list. */ esc_attr_e( '%1$s is now field %2$d.', 'wp-views' ); ?>"
				data-limit="<?php /* translators: %d: maximum number of fields. */ echo esc_attr( sprintf( __( 'You have selected the maximum of %d fields.', 'wp-views' ), MAX_CARD_FIELDS ) ); ?>"
				data-scope="<?php esc_attr_e( 'The field list now shows the fields available for this source and content type.', 'wp-views' ); ?>"></p>
			<template id="tadl-view-field-template">
				<li>
					<div class="tadl-field-bar">
						<button type="button" class="button-link tadl-field-toggle" data-action="toggle" aria-expanded="false"><span data-name></span></button>
						<div class="tadl-field-actions">
							<button type="button" class="button button-small" data-action="up"><?php esc_html_e( 'Move up', 'wp-views' ); ?></button>
							<button type="button" class="button button-small" data-action="down"><?php esc_html_e( 'Move down', 'wp-views' ); ?></button>
							<button type="button" class="button-link button-link-delete" data-action="remove"><?php esc_html_e( 'Remove', 'wp-views' ); ?></button>
						</div>
					</div>
					<div class="tadl-field-options" hidden>
						<input type="hidden" data-prop="key">
						<label><?php esc_html_e( 'Label', 'wp-views' ); ?>
							<input type="text" data-prop="label" maxlength="100" placeholder="<?php esc_attr_e( 'No label', 'wp-views' ); ?>">
						</label>
						<label data-option="textAlignment"><span data-select-label><?php esc_html_e( 'Text alignment', 'wp-views' ); ?></span>
							<select data-prop="text_alignment">
								<option value="default"><?php esc_html_e( 'Theme default', 'wp-views' ); ?></option>
								<option value="center"><?php esc_html_e( 'Center', 'wp-views' ); ?></option>
							</select>
						</label>
						<label data-option="imageLink"><span data-select-label><?php esc_html_e( 'Image links to', 'wp-views' ); ?></span>
							<select data-prop="image_link"></select>
						</label>
						<label data-option="format"><span data-select-label><?php esc_html_e( 'Format', 'wp-views' ); ?></span>
							<select data-prop="format">
								<option value="auto"><?php esc_html_e( 'Automatic', 'wp-views' ); ?></option>
								<option value="text"><?php esc_html_e( 'Plain text', 'wp-views' ); ?></option>
								<option value="date"><?php esc_html_e( 'Site date', 'wp-views' ); ?></option>
								<option value="datetime"><?php esc_html_e( 'Site date and time', 'wp-views' ); ?></option>
								<option value="weekday"><?php esc_html_e( 'Weekday, date and time', 'wp-views' ); ?></option>
								<option value="custom"><?php esc_html_e( 'Custom date format', 'wp-views' ); ?></option>
								<option value="link"><?php esc_html_e( 'Link', 'wp-views' ); ?></option>
								<option value="button"><?php esc_html_e( 'Button', 'wp-views' ); ?></option>
								<option value="shortcode"><?php esc_html_e( 'Shortcode button', 'wp-views' ); ?></option>
							</select>
						</label>
						<div data-option="date">
							<label><?php esc_html_e( 'Date and time format', 'wp-views' ); ?>
								<input type="text" class="code" data-prop="date_time_format" maxlength="100" placeholder="l, M jS, g:ia">
							</label>
							<label><?php esc_html_e( 'Date-only format', 'wp-views' ); ?>
								<input type="text" class="code" data-prop="date_only_format" maxlength="100" placeholder="<?php echo esc_attr( get_option( 'date_format' ) ); ?>">
							</label>
							<a href="https://wordpress.org/documentation/article/customize-date-and-time-format/"><?php esc_html_e( 'WordPress date and time formats', 'wp-views' ); ?></a>
						</div>
						<label data-option="width"><span data-select-label><?php esc_html_e( 'Button width', 'wp-views' ); ?></span>
							<select data-prop="button_width">
								<option value="fit"><?php esc_html_e( 'Fit to text', 'wp-views' ); ?></option>
								<option value="full"><?php esc_html_e( 'Full width', 'wp-views' ); ?></option>
							</select>
						</label>
						<label data-option="alignment"><span data-select-label><?php esc_html_e( 'Button alignment', 'wp-views' ); ?></span>
							<select data-prop="align">
								<option value="start"><?php esc_html_e( 'Start', 'wp-views' ); ?></option>
								<option value="center"><?php esc_html_e( 'Center', 'wp-views' ); ?></option>
								<option value="end"><?php esc_html_e( 'End', 'wp-views' ); ?></option>
							</select>
						</label>
						<label data-option="appearance"><span data-select-label><?php esc_html_e( 'Button appearance', 'wp-views' ); ?></span>
							<select data-prop="button_style">
								<option value="theme"><?php esc_html_e( 'Theme default', 'wp-views' ); ?></option>
								<option value="custom"><?php esc_html_e( 'Custom', 'wp-views' ); ?></option>
							</select>
						</label>
						<div data-option="buttonStyle">
							<p class="description"><?php esc_html_e( 'Enter six-digit hex colors or use the color pickers. The preview applies readable text colors and keeps the button opaque when fading would reduce text contrast.', 'wp-views' ); ?></p>
							<?php button_style_controls(); ?>
							<details class="tadl-button-hover">
								<summary><?php esc_html_e( 'Hover appearance', 'wp-views' ); ?></summary>
								<?php button_style_controls( true ); ?>
							</details>
						</div>
						<label data-option="caption"><span data-select-label><?php esc_html_e( 'Use for link text', 'wp-views' ); ?></span>
							<select data-prop="link_text_field">
								<option value="title"><?php esc_html_e( 'Item title', 'wp-views' ); ?></option>
								<option value=""><?php esc_html_e( 'Custom text', 'wp-views' ); ?></option>
							</select>
						</label>
						<label data-option="link">
							<span data-link-label data-text="<?php esc_attr_e( 'Link text', 'wp-views' ); ?>" data-fallback="<?php esc_attr_e( 'Fallback text', 'wp-views' ); ?>"></span>
							<input type="text" data-prop="link_text" maxlength="100" placeholder="<?php esc_attr_e( 'Use the item title', 'wp-views' ); ?>">
						</label>
					</div>
				</li>
			</template>
		</td>
	</tr>
	<?php
}
