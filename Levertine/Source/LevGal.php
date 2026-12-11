<?php
/**
 * @package Levertine Gallery
 * @copyright 2014 Peter Spicer (levertine.com)
 * @license LGPL (v3)
 *
 * @version 2.0.0 / elkarte
 */

namespace Addons\Levertine\Source;

use Addons\Levertine\Source\Helper\Http;
use ElkArte\AbstractController;
use ElkArte\Languages\Txt;

/**
 * This file deals with the foundations of the gallery.
 */
class LevGal extends AbstractController
{
	public function action_index()
	{
		// Pass through if we ever get here
		$this->Media();
	}

	public function Media()
	{
		global $txt, $modSettings;

		// For things we will want within the gallery.
		Txt::load('Levertine/LevGal');

		if (!allowedTo('lgal_view'))
		{
			// If they're a guest, this will catch them.
			Txt::load('Levertine/LevGal-Errors');
			is_not_guest($txt['cannot_lgal_view']);

			// If they're not, this will instead catch them.
			$_GET['topic'] = '';
			$_GET['board'] = '';
			$_GET['action'] = '';
			writeLog(true);
			Http::fatalError('cannot_lgal_view');
		}

		// OK, dispatch time. First, can we load the class in question?
		$action = 'Home';
		if (!empty($_GET['sa']))
		{
			// Check it's valid and attempt to load it. Remember we can't load the abstract class,
			// better not do that.
			if (is_string($_GET['sa']) && preg_match('~^[a-z]+$~i', $_GET['sa']) && strtolower($_GET['sa']) !== 'abstract')
			{
				$action = ucfirst(strtolower($_GET['sa']));
			}
			else
			{
				Http::fatalError('levgal_invalid_action');
			}
		}

		// Old Aeva Media / SMF Media Gallery URLs, e.g. ?action=media;sa=media;in=123.
		// While we are rendering the other gallery's content, keep those links working.
		if (!empty($modSettings['lgal_import_rendering']))
		{
			$this->routeLegacyUrl();
		}

		// So it's probably legitimate. Let's try to load it.
		$class = '\Addons\Levertine\Source\Action\\' . $action;
		if (!class_exists($class))
		{
			Http::fatalError('levgal_invalid_action');
		}

		try
		{
			$handler = new $class();
			$sub_action = isset($_GET['sub']) && is_string($_GET['sub']) && preg_match('~^[a-z_]+$~i', $_GET['sub']) ? ucfirst(strtolower($_GET['sub'])) : 'Index';
			$method = 'action' . $sub_action;

			if (method_exists($handler, $method))
			{
				$handler->$method();
			}
			else
			{
				Http::fatalError('levgal_invalid_action');
			}
		}
		catch (\RuntimeException $e)
		{
			// This means it wasn't a valid class.
			Http::fatalError('levgal_invalid_action');
		}
	}

	/**
	 * Maps legacy Aeva Media / SMF Media Gallery URLs onto their LevGal equivalents.
	 *
	 * Aeva used ?action=media;sa=media;in=123 for the file itself, ?action=media;sa=item;in=123
	 * for the item page and ?action=media;sa=album;in=123 for an album. LevGal uses the pretty
	 * routes ?media/file/123/, ?media/item/123/ and ?media/album/123/ instead.
	 *
	 * @return void
	 */
	protected function routeLegacyUrl()
	{
		global $scripturl;

		$legacy = [
			'media' => 'file',
			'item' => 'item',
			'album' => 'album',
		];

		$sa = isset($_GET['sa']) && is_string($_GET['sa']) ? strtolower($_GET['sa']) : '';
		$item = $_GET['in'] ?? null;

		if (!isset($legacy[$sa]) || !is_string($item) || !ctype_digit($item) || (int) $item < 1)
		{
			return;
		}

		// Aeva requested other sizes with a flag on the same URL, LevGal uses a sub action.
		$sub = '';
		if ($sa === 'media')
		{
			foreach (['thumb', 'preview', 'download'] as $view)
			{
				if (isset($_GET[$view]))
				{
					$sub = $view . '/';
					break;
				}
			}
		}

		Http::hardRedirect($scripturl . '?media/' . $legacy[$sa] . '/' . (int) $item . '/' . $sub);
	}
}

function levgal_pageindex($base_url, $current_page, $num_pages, $hash_tag = '')
{
	global $modSettings, $txt, $settings;

	$links = [];
	// First, the << and previous links, requires us to be on any page that isn't the first one.
	if ($current_page > 1)
	{
		$links[] = '<a class="navPages" href="' . $base_url . $hash_tag . '">&laquo;</a>';
		$links[] = '<a class="navPages" href="' . $base_url . 'page-' . ($current_page - 1) . $hash_tag . '">' . str_replace('{prev_txt}', $txt['prev'], $settings['page_index_template']['previous_page']) . '</a>';
	}

	// Shamelessly borrowed from constructPageIndex. But without quite so much faff.
	$PageContiguous = ($modSettings['compactTopicPagesContiguous'] - ($modSettings['compactTopicPagesContiguous'] % 2)) / 2;

	// Show the first page. (>1< ... 6 7 [8] 9 10 ... 15)
	if ($current_page > ($PageContiguous + 1))
	{
		$links[] = '<a class="navPages" href="' . $base_url . $hash_tag . '">1</a>';
	}

	// Show the ... after the first page.  (1 >...< 6 7 [8] 9 10 ... 15)
	if ($current_page > ($PageContiguous + 2))
	{
		$links[] = '<span style="font-weight: bold;" onclick="' . htmlspecialchars('levgal_expandPages(this, ' . JavaScriptEscape($base_url . 'page-%1$d/') . ', ' . 2 . ', ' . ($current_page - $PageContiguous - 1) . ');') . '" onmouseover="this.style.cursor = \'pointer\';"> ... </span>';
	}

	// Show the pages before the current one. (1 ... >6 7< [8] 9 10 ... 15)
	for ($nCont = $PageContiguous; $nCont >= 1; $nCont--)
	{
		if ($current_page > $nCont)
		{
			$this_page = $current_page - $nCont;
			$links[] = '<a class="navPages" href="' . $base_url . ((int) $this_page !== 1 ? 'page-' . $this_page . '/' : '') . $hash_tag . '">' . $this_page . '</a>';
		}
	}

	// Show the current page. (1 ... 6 7 >[8]< 9 10 ... 15)
	$links[] = '<span class="current_page">' . $current_page . '</span>';

	// Show the pages after the current one... (1 ... 6 7 [8] >9 10< ... 15)
	for ($nCont = 1; $nCont <= $PageContiguous; $nCont++)
	{
		if ($current_page + $nCont <= $num_pages)
		{
			$this_page = $current_page + $nCont;
			$links[] = '<a class="navPages" href="' . $base_url . 'page-' . $this_page . $hash_tag . '">' . $this_page . '</a>';
		}
	}

	// Show the '...' part near the end. (1 ... 6 7 [8] 9 10 >...< 15)
	if ($current_page + $PageContiguous + 1 < $num_pages)
	{
		$links[] = '<span style="font-weight: bold;" onclick="levgal_expandPages(this, \'' . ($base_url . 'page-%1$d/') . '\', ' . ($current_page + $PageContiguous + 1) . ', ' . ($num_pages - 1) . ');" onmouseover="this.style.cursor=\'pointer\';"> ... </span>';
	}

	// Show the last number in the list. (1 ... 6 7 [8] 9 10 ... >15<)
	if ($current_page + $PageContiguous < $num_pages)
	{
		$links[] = '<a class="navPages" href="' . $base_url . 'page-' . $num_pages . $hash_tag . '">' . $num_pages . '</a>';
	}

	// Lastly, the next and >> links, which require us to be on any page that isn't the last one.
	if ($current_page < $num_pages)
	{
		$links[] = '<a class="navPages" href="' . $base_url . 'page-' . ($current_page + 1) . $hash_tag .'">' . str_replace('{next_txt}', $txt['next'], $settings['page_index_template']['next_page']) . '</a>';
		$links[] = '<a class="navPages" href="' . $base_url . 'page-' . ($num_pages) . $hash_tag . '">&raquo;</a>';
	}

	$wrapped = array_map(
		static function ($el) {
			return "<li class=\"linavPages\">$el</li>";
		},
		$links
	);

	return '<ul class="pagelinks">' . implode(' ', $wrapped) . '</ul>';
}
