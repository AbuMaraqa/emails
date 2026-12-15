<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;

// The skeleton's welcome page is gone with its Vite entry: the site opens on the admin.
Route::get('/', fn () => redirect('/'.Locales::default().'/admin'));
