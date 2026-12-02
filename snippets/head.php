<?php

/** @var \Kirby\Cms\Page $page */
foreach ($page->metadata()->tags() as $tag) {
	echo $tag . PHP_EOL;
}
