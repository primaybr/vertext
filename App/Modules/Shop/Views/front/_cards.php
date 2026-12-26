<?php foreach ($items as $item) { echo \App\Theme\ThemeEngine::partial('modules/shop/front/_card', ['item' => $item, 't' => $t]); } ?>
