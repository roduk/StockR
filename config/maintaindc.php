<?php

/*
 * The link MaintainDC uses to keep its parts and stock in step with StockR.
 * Both values come from .env; the key is shared with MaintainDC's StockR settings.
 */
return [
    // The API key MaintainDC sends as a bearer token. Leave empty to turn the link off.
    'key' => env('STOCKR_MAINTAINDC_KEY'),

    // Email of the StockR user that stock changes from MaintainDC are recorded under.
    'user' => env('STOCKR_MAINTAINDC_USER'),
];
