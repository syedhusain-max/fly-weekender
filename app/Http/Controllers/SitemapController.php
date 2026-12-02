<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            ['loc' => route('home'), 'priority' => '1.0'],
            ['loc' => route('disclosure'), 'priority' => '0.4'],
        ];

        foreach (TripSearchController::POPULAR_LANDING_ROUTES as $route) {
            $urls[] = [
                'loc' => route('landing.route', [
                    'origin' => $route['origin'],
                    'passport' => $route['passport'],
                ]),
                'priority' => '0.8',
            ];
        }

        $today = now()->toDateString();
        $xmlLines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($urls as $item) {
            $loc = htmlspecialchars($item['loc'], ENT_XML1);
            $xmlLines[] = "  <url><loc>{$loc}</loc><lastmod>{$today}</lastmod><priority>{$item['priority']}</priority></url>";
        }

        $xmlLines[] = '</urlset>';

        return response(implode("\n", $xmlLines), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}

