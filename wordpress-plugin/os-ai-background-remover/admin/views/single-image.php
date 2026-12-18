<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$is_media = 'osbg-media' === $page;
?>
<div class="osbg-grid osbg-workspace" data-osbg-uploader>
	<form class="osbg-card" data-osbg-form>
		<h2>Photos</h2>
		<div class="osbg-drop" data-osbg-drop>
			<span class="dashicons dashicons-upload" aria-hidden="true"></span>
			<p>Drop JPEG, PNG or WebP photos here</p>
			<p class="osbg-muted">Up to 20 photos, <?php echo esc_html( size_format( Security::upload_limit() ) ); ?> each</p>
			<div class="osbg-actions">
				<button class="button <?php echo $is_media ? '' : 'button-primary'; ?>" type="button" data-osbg-browse>Choose Photos</button>
				<button class="button <?php echo $is_media ? 'button-primary' : ''; ?>" type="button" data-osbg-media>Media Library</button>
			</div>
			<input type="file" accept="image/jpeg,image/png,image/webp" data-osbg-file multiple hidden>
		</div>
		<p class="osbg-source-name" data-osbg-source>No image selected</p>
		<h2>Processing options</h2>
		<div class="osbg-fields">
			<label>Background<select name="background_type"><option value="white" <?php selected( strtoupper( $settings['background'] ), '#FFFFFF' ); ?>>Pure white</option><option value="transparent">Transparent</option><option value="custom" <?php selected( strtoupper( $settings['background'] ) !== '#FFFFFF' ); ?>>Custom color</option></select></label>
			<label data-osbg-color hidden>Custom color<input type="color" name="color" value="<?php echo esc_attr( $settings['background'] ); ?>"></label>
			<label>AI model<select name="model"><?php foreach ( Settings::models() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['model'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label>Output format<select name="format"><?php foreach ( Security::FORMATS as $value => $mime ) : ?><option <?php selected( $settings['format'], $value ); ?>><?php echo esc_html( $value ); ?></option><?php endforeach; ?></select></label>
			<label>Quality (%)<input type="number" name="quality" min="1" max="100" value="<?php echo esc_attr( $settings['quality'] ); ?>"></label>
			<label>Dimensions<select name="dimension_mode"><option value="original">Original size</option><option value="custom">Custom size</option></select></label>
			<label>Padding (px)<input type="number" name="padding" min="0" max="8191" value="0"></label>
			<label data-osbg-dimension hidden>Width (px)<input type="number" name="width" min="1" max="16383"></label>
			<label data-osbg-dimension hidden>Height (px)<input type="number" name="height" min="1" max="16383"></label>
			<label class="osbg-check osbg-full" data-osbg-dimension hidden><input type="checkbox" name="maintain_aspect_ratio" checked> Derive the missing dimension proportionally</label>
			<label class="osbg-check osbg-full"><input type="checkbox" name="center_subject"> Center the visible subject</label>
		</div>
		<div class="osbg-actions osbg-submit">
			<button class="button button-primary" type="submit" data-osbg-process disabled>Remove the background</button>
			<button class="button" type="reset">Reset</button>
			<button class="button" type="button" data-osbg-stop hidden>Stop after this photo</button>
			<span class="spinner" data-osbg-spinner></span>
		</div>
	</form>
	<section class="osbg-card">
		<h2>Before and after</h2>
		<label data-osbg-photo-picker hidden>Review photo <select data-osbg-photos></select></label>
		<div class="osbg-compare">
			<figure><figcaption>Original</figcaption><div class="osbg-preview" data-osbg-original-box><span>Select an image</span><img alt="Original image" hidden></div><p data-osbg-input-meta></p></figure>
			<figure><figcaption>Processed</figcaption><div class="osbg-preview" data-osbg-result-box><span>Processed image appears here</span><img alt="Processed image" hidden></div><p data-osbg-output-meta></p></figure>
		</div>
		<div class="osbg-actions">
			<a class="button" data-osbg-download download hidden>Download</a>
			<button class="button button-primary" type="button" data-osbg-save hidden>Save to Media Library</button>
			<button class="button" type="button" data-osbg-save-all hidden>Save All to Media Library</button>
			<a data-osbg-edit hidden>Edit Media Attachment</a>
		</div>
		<p data-osbg-status class="osbg-status" role="status" aria-live="polite"></p>
	</section>
</div>
