<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

/** @var array $_ */
// Frontend translations: loads l10n/{lang}.js (OC.L10N.register) for the
// user's language before main.js runs, so the Vue UI renders translated.
// (l10n/*.json cannot be fetched directly — .htaccess does not serve .json.)
translation('yet_another_shopping_list');
script('yet_another_shopping_list', 'main');
style('yet_another_shopping_list', 'main');
?>

<div id="yet-another-shopping-list"></div>