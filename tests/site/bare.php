<?php
/**
 * The plugin's output on an otherwise empty page.
 */
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Visit us</title>
	<style>body { margin: 0; font: 16px/1.5 sans-serif; }</style>
	<?php wp_head(); ?>
</head>
<body>
	<main><?php the_post(); ?><?php the_content(); ?></main>
	<?php wp_footer(); ?>
</body>
</html>
