<?php
/**
 * Our title, cause and fix for each rule of the written list (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

/**
 * The copy, kept apart from Rules so both files stay short. Read it through Rules.
 */
final class RulesCopy {

	/**
	 * Every written-list rule's copy, translated, keyed by rule id.
	 *
	 * @return array<string, array{title: string, cause: string, fix: string}>
	 */
	public static function all(): array {
		return array_merge( self::names(), self::visuals(), self::headings(), self::regions(), self::behaviour() );
	}

	/**
	 * Images, links, buttons and form fields without a name.
	 *
	 * @return array<string, array{title: string, cause: string, fix: string}>
	 */
	private static function names(): array {
		return array(
			'image-alt'       => self::rule(
				__( 'Image without alt text', 'performant-accessibility-checker' ),
				__( 'An image has no alt attribute, so a screen reader reads its file name or nothing.', 'performant-accessibility-checker' ),
				__( 'Add alt text in the image block, or in the media library and switch on the fix.', 'performant-accessibility-checker' )
			),
			'link-name'       => self::rule(
				__( 'Link without text', 'performant-accessibility-checker' ),
				__( 'A link has no text, often an icon or an image without alt text.', 'performant-accessibility-checker' ),
				__( 'Give the image alt text, or add text to the link.', 'performant-accessibility-checker' )
			),
			'button-name'     => self::rule(
				__( 'Button without text', 'performant-accessibility-checker' ),
				__( 'A button has no text, often an icon.', 'performant-accessibility-checker' ),
				__( "Add text or an aria-label in the block's or the theme's settings.", 'performant-accessibility-checker' )
			),
			'label'           => self::rule(
				__( 'Form field without a label', 'performant-accessibility-checker' ),
				__( 'A form field has no label, so nobody using a screen reader knows what to type.', 'performant-accessibility-checker' ),
				__( "Add a label in the form plugin's field settings; a placeholder is not a label.", 'performant-accessibility-checker' )
			),
			'select-name'     => self::rule(
				__( 'Drop-down list without a label', 'performant-accessibility-checker' ),
				__( 'A drop-down list has no label, so someone using a screen reader hears the choices but not what they are choosing.', 'performant-accessibility-checker' ),
				__( "Add a label to the field in the form plugin's field settings, or in the block's settings.", 'performant-accessibility-checker' )
			),
			'input-image-alt' => self::rule(
				__( 'Image button without alt text', 'performant-accessibility-checker' ),
				__( 'A button made of an image has no alt text, so a screen reader cannot say what it does.', 'performant-accessibility-checker' ),
				__( "Add alt text that names the action (\"Search\", \"Send\") in the form plugin's button settings, or ask the theme's author to add it.", 'performant-accessibility-checker' )
			),
		);
	}

	/**
	 * Colour, frames and alt text that repeats.
	 *
	 * @return array<string, array{title: string, cause: string, fix: string}>
	 */
	private static function visuals(): array {
		return array(
			'color-contrast'      => self::rule(
				__( 'Text too pale to read', 'performant-accessibility-checker' ),
				__( 'Text is too pale against its background.', 'performant-accessibility-checker' ),
				__( "Change the colour in the block's or the theme's settings until the ratio is at least 4.5 to 1 (3 to 1 for large text).", 'performant-accessibility-checker' )
			),
			'link-in-text-block'  => self::rule(
				__( 'Link shown by colour alone', 'performant-accessibility-checker' ),
				__( 'A link in a paragraph differs from the text around it only by its colour, so someone who cannot tell the colours apart does not see it.', 'performant-accessibility-checker' ),
				__( "Underline links in paragraphs, in the theme's settings or Appearance → Editor → Styles.", 'performant-accessibility-checker' )
			),
			'frame-title'         => self::rule(
				__( 'Embedded frame without a title', 'performant-accessibility-checker' ),
				__( 'An embedded frame, such as a video or a map, has no title, so a screen reader cannot say what it holds.', 'performant-accessibility-checker' ),
				__( 'Add a title attribute to the embed code in a Custom HTML block, or update the plugin that adds the embed.', 'performant-accessibility-checker' )
			),
			'image-redundant-alt' => self::rule(
				__( 'Alt text repeats the text beside it', 'performant-accessibility-checker' ),
				__( 'An image\'s alt text is the same as the text next to it, so a screen reader reads the same words twice.', 'performant-accessibility-checker' ),
				__( 'Change the alt text in the image block or the media library to say something the text does not, or leave it empty if the image adds nothing.', 'performant-accessibility-checker' )
			),
		);
	}

	/**
	 * Language, title and headings.
	 *
	 * @return array<string, array{title: string, cause: string, fix: string}>
	 */
	private static function headings(): array {
		return array(
			'html-has-lang'        => self::rule(
				__( 'Page language not set', 'performant-accessibility-checker' ),
				__( "The page doesn't say what language it is in.", 'performant-accessibility-checker' ),
				__( "The theme's header.php lacks language_attributes(): update or change the theme. Or switch on the fix \"Add the page's language\" on the Fixes tab (WordPress 6.9 and later).", 'performant-accessibility-checker' )
			),
			'document-title'       => self::rule(
				__( 'Page without a title', 'performant-accessibility-checker' ),
				__( 'The page has no title, so the browser tab and a screen reader cannot say which page this is.', 'performant-accessibility-checker' ),
				__( 'Give the page a title in the editor, and update or change the theme if it does not output one.', 'performant-accessibility-checker' )
			),
			'heading-order'        => self::rule(
				__( 'Heading levels skipped', 'performant-accessibility-checker' ),
				__( 'A heading jumps more than one level down, for example from H2 to H4, so someone moving through the headings with a screen reader thinks a part is missing.', 'performant-accessibility-checker' ),
				__( "Change the heading's level in the heading block's toolbar so each level follows the one above it; use the block's style settings for size.", 'performant-accessibility-checker' )
			),
			'empty-heading'        => self::rule(
				__( 'Empty heading', 'performant-accessibility-checker' ),
				__( 'A heading has no text, so a screen reader announces a heading and then nothing.', 'performant-accessibility-checker' ),
				__( 'Add text to the heading block in the editor, or remove it; use a Spacer block for space.', 'performant-accessibility-checker' )
			),
			'page-has-heading-one' => self::rule(
				__( 'No main heading', 'performant-accessibility-checker' ),
				__( 'The page has no level-one heading, so someone using a screen reader cannot jump to where its content starts.', 'performant-accessibility-checker' ),
				__( 'Show the page title as a heading, in the theme or the Title block, or make the first heading block an H1.', 'performant-accessibility-checker' )
			),
		);
	}

	/**
	 * Landmarks and lists.
	 *
	 * @return array<string, array{title: string, cause: string, fix: string}>
	 */
	private static function regions(): array {
		return array(
			'region'            => self::rule(
				__( 'Content outside the page regions', 'performant-accessibility-checker' ),
				__( 'Some content sits outside the header, main area and footer, so someone using a screen reader to move between them can miss it.', 'performant-accessibility-checker' ),
				__( 'Move the content into the template\'s header, content or footer in Appearance → Editor, or ask the author of the plugin or theme that adds it.', 'performant-accessibility-checker' )
			),
			'landmark-one-main' => self::rule(
				__( 'No main region', 'performant-accessibility-checker' ),
				__( 'The page does not mark where its main content is, so someone using a screen reader cannot jump straight to it.', 'performant-accessibility-checker' ),
				__( 'Set the content group of the template to the main element in Appearance → Editor (the block\'s Advanced settings), or update or change the theme.', 'performant-accessibility-checker' )
			),
			'list'              => self::rule(
				__( 'List with wrong content', 'performant-accessibility-checker' ),
				__( 'A list holds something other than list items, so a screen reader miscounts it or reads it out of order.', 'performant-accessibility-checker' ),
				__( 'Rebuild it with the List block in the editor, or update the plugin or theme that writes the list.', 'performant-accessibility-checker' )
			),
			'listitem'          => self::rule(
				__( 'List item outside a list', 'performant-accessibility-checker' ),
				__( 'A list item is not inside a list, so a screen reader does not read it as part of one.', 'performant-accessibility-checker' ),
				__( 'Rebuild it with the List block in the editor, or update the plugin or theme that writes the list.', 'performant-accessibility-checker' )
			),
		);
	}

	/**
	 * Keyboard, zoom, focus and the parts of the page that repeat.
	 *
	 * @return array<string, array{title: string, cause: string, fix: string}>
	 */
	private static function behaviour(): array {
		return array(
			'bypass'            => self::rule(
				__( 'No way to skip the menu', 'performant-accessibility-checker' ),
				__( 'Someone using a keyboard must go through the whole menu on every page before reaching the content.', 'performant-accessibility-checker' ),
				__( 'Use a theme that adds a "Skip to content" link, or mark the content group as the main element in Appearance → Editor.', 'performant-accessibility-checker' )
			),
			'skip-link'         => self::rule(
				__( 'Skip link goes nowhere', 'performant-accessibility-checker' ),
				__( 'The "Skip to content" link points at something that is not on the page, so a keyboard user who follows it stays where they were.', 'performant-accessibility-checker' ),
				__( "Make the link's target match the id of the content area in the theme, or update or change the theme.", 'performant-accessibility-checker' )
			),
			'duplicate-id-aria' => self::rule(
				__( 'Same id used twice', 'performant-accessibility-checker' ),
				__( 'Two elements share an id that a label or description points to, so a screen reader may read the wrong label.', 'performant-accessibility-checker' ),
				__( "Change one of the ids in the block's Advanced settings (HTML anchor), or update the plugin or theme that repeats it.", 'performant-accessibility-checker' )
			),
			'meta-viewport'     => self::rule(
				__( 'Zoom is turned off', 'performant-accessibility-checker' ),
				__( 'The page stops visitors zooming in on a phone, so someone with low vision cannot enlarge the text.', 'performant-accessibility-checker' ),
				__( "Remove user-scalable=no and maximum-scale from the theme's viewport tag, or update or change the theme. Or switch on the fix \"Let visitors zoom the page\" on the Fixes tab (WordPress 6.9 and later).", 'performant-accessibility-checker' )
			),
			'target-size'       => self::rule(
				__( 'Tap target too small', 'performant-accessibility-checker' ),
				__( 'A link or button is smaller than 24 by 24 pixels and close to another, so it is easy to tap the wrong one.', 'performant-accessibility-checker' ),
				__( "Make it larger or add space around it in the block's or the theme's settings, often the padding of menu or social icons.", 'performant-accessibility-checker' )
			),
			'aria-hidden-focus' => self::rule(
				__( 'Hidden element can be reached by keyboard', 'performant-accessibility-checker' ),
				__( 'Something hidden from screen readers can still receive keyboard focus, so a screen reader user lands on it and hears nothing.', 'performant-accessibility-checker' ),
				__( 'Update the plugin or theme that adds it, often a slider or a menu, or ask its author to make hidden parts unfocusable.', 'performant-accessibility-checker' )
			),
			'tabindex'          => self::rule(
				__( 'Keyboard order forced', 'performant-accessibility-checker' ),
				__( 'An element forces its way into the keyboard order, so someone using the Tab key jumps around the page in an unexpected order.', 'performant-accessibility-checker' ),
				__( 'Remove the tabindex above 0 from the Custom HTML block, or update the plugin or theme that adds it.', 'performant-accessibility-checker' )
			),
		);
	}

	/**
	 * One rule's copy.
	 *
	 * @param string $title Short statement of the problem.
	 * @param string $cause What a visitor meets.
	 * @param string $fix   Where in WordPress to change it.
	 * @return array{title: string, cause: string, fix: string}
	 */
	private static function rule( string $title, string $cause, string $fix ): array {
		return array(
			'title' => $title,
			'cause' => $cause,
			'fix'   => $fix,
		);
	}
}
