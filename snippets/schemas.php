<?php

/** @var \Kirby\Cms\Page $page */
echo '<script type="application/ld+json">' . json_encode($page->metadata()->schema(), JSON_UNESCAPED_UNICODE) . '</script>';
