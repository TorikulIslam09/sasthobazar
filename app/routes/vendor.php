<?php
/** Vendor panel routes (http://localhost/sasthobazar/vendor-panel/...) */
/** @var Router $router */

$router->get('/login', 'AuthController@vendorLoginForm', ['guard' => 'guest']);
$router->post('/login', 'AuthController@vendorLogin', ['guard' => 'guest']);
$router->get('/register', 'VendorRegisterController@form', ['guard' => 'guest']);
$router->post('/register', 'VendorRegisterController@store', ['guard' => 'guest']);
$router->post('/logout', 'AuthController@vendorLogout', ['guard' => 'vendor']);

// API for the pickup address dropdowns
$router->get('/api/locations', 'LocationController@index');
$router->get('/api/locations/{parentId:\d+}', 'LocationController@index');

$router->group(['guard' => 'vendor'], function (Router $r) {
    $r->get('/', 'VendorDashboardController@index');

    $r->get('/products', 'VendorOrderController@products');
    $r->get('/products/create', 'VendorProductController@create');
    $r->post('/products', 'VendorProductController@store');
    $r->get('/products/{id:\d+}/edit', 'VendorProductController@edit');
    $r->post('/products/{id:\d+}', 'VendorProductController@update');
    $r->post('/products/{id:\d+}/stock', 'VendorProductController@stock');
    $r->get('/orders', 'VendorOrderController@index');
    $r->get('/orders/{id:\d+}', 'VendorOrderController@show');
    $r->get('/orders/{id:\d+}/slip', 'VendorOrderController@slip');
    $r->post('/orders/{id:\d+}/status', 'VendorOrderController@status');
    $r->get('/returns', 'VendorOrderController@returns');

    $r->get('/reports', 'VendorReportController@index');
    $r->get('/reports/export', 'VendorReportController@export');
    $r->get('/categories', 'VendorCategoryController@index');
    $r->post('/categories', 'VendorCategoryController@store');
    $r->get('/offers', 'VendorOfferController@index');
    $r->get('/offers/create', 'VendorOfferController@create');
    $r->get('/offers/lookup/products', 'VendorOfferController@lookupProducts');
    $r->post('/offers', 'VendorOfferController@store');
    $r->get('/offers/{id:\d+}/edit', 'VendorOfferController@edit');
    $r->post('/offers/{id:\d+}', 'VendorOfferController@update');
    $r->post('/offers/{id:\d+}/toggle', 'VendorOfferController@toggle');
    $r->post('/offers/{id:\d+}/delete', 'VendorOfferController@destroy');

    $r->get('/payouts', 'VendorWalletController@index');
    $r->post('/payouts', 'VendorWalletController@request');
    $r->get('/profile', 'VendorWalletController@profile');
    $r->get('/id-card', 'VendorIdCardController@show');
    $r->post('/id-card', 'VendorIdCardController@save');
    $r->post('/profile', 'VendorWalletController@update');
    $r->get('/documents/{doc:[a-z_]+}', 'VendorWalletController@document');
});
