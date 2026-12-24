<?php

use Illuminate\Support\Facades\Route;

// The start page is served by public/index.php from ready-made files. A request only gets here if there are none and
// they could not be made either.
Route::get('/', fn () => abort(503));
