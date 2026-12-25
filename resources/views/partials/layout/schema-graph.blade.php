@php
    $knowsAboutList = [
        'https://en.wikipedia.org/wiki/Dubai',
        'https://en.wikipedia.org/wiki/Desert_safari',
        'https://en.wikipedia.org/wiki/Dune_bashing',
        'Dubai Desert Safari',
        'Dune Buggy Rental Dubai',
        'Quad Biking Dubai',
        'Lahbab Red Dunes',
        'Dubai Tourism',
    ];
    if (!empty($settings['google_primary_category'])) {
        $knowsAboutList[] = trim((string) $settings['google_primary_category']);
    }
    $knowsAboutList = array_values(array_unique($knowsAboutList));

    $areaServedList = [
        [
            '@type' => 'AdministrativeArea',
            'name' => 'Dubai',
            'sameAs' => 'https://www.wikidata.org/wiki/Q612',
        ],
        [
            '@type' => 'Country',
            'name' => 'United Arab Emirates',
            'sameAs' => 'https://www.wikidata.org/wiki/Q878',
        ],
    ];
    if (!empty($settings['google_service_area'])) {
        $existingAreas = ['dubai', 'united arab emirates', 'uae'];
        foreach (preg_split('/[\r\n,;]+/', (string) $settings['google_service_area']) as $customArea) {
            $customArea = trim((string) $customArea);
            if ($customArea !== '' && !in_array(strtolower($customArea), $existingAreas, true)) {
                $existingAreas[] = strtolower($customArea);
                $areaServedList[] = [
                    '@type' => 'AdministrativeArea',
                    'name' => $customArea,
                ];
            }
        }
    }

    $cleanStreetAddress = trim((string) $siteAddress);
    if ($cleanStreetAddress === '' || strcasecmp($cleanStreetAddress, 'Dubai, United Arab Emirates') === 0) {
        $cleanStreetAddress = 'Al Fahidi, Bur Dubai';
    }
    $cleanPostalCode = trim((string) $sitePostalCode);
    if ($cleanPostalCode === '00000') {
        $cleanPostalCode = '';
    }
    $settingsArrForSocial = is_array($settings ?? null) ? $settings : (method_exists($settings ?? null, 'toArray') ? $settings->toArray() : []);
    $sameAsLinks = \App\Services\SocialProfileService::getSameAsUrls($settingsArrForSocial);
@endphp
<!-- Global Unified @graph JSON-LD Entity Knowledge Graph & Speakable Schema -->
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@graph": [
    {
      "@@type": "TravelAgency",
      "@@id": {!! json_encode(url('/') . '#organization', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "name": {!! json_encode($settings['site_name'] ?? 'Dunes Discovery Tourism LLC', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "legalName": "Dunes Discovery Tourism LLC",
      "alternateName": ["Dunes Discovery", "Dunes Discovery Tourism", "Dunes Discovery Dubai"],
      "description": {!! json_encode($settings['site_description'] ?? 'Licensed Dubai Destination Management Company offering premium Desert Safaris, 1000cc Dune Buggy Rentals, Quad Biking, Dhow Cruise Dinners, and Abu Dhabi City Tours.', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "url": {!! json_encode(url('/'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "logo": {!! json_encode($siteLogo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "image": {!! json_encode(!empty($settings['site_default_image']) ? (str_starts_with($settings['site_default_image'], 'http') ? $settings['site_default_image'] : asset(ltrim($settings['site_default_image'], '/'))) : (!empty($settings['seo_default_og_image']) ? (str_starts_with($settings['seo_default_og_image'], 'http') ? $settings['seo_default_og_image'] : asset(ltrim($settings['seo_default_og_image'], '/'))) : asset('images/desert-safari-poster.webp')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "telephone": {!! json_encode($phone, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "email": {!! json_encode($email, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "priceRange": {!! json_encode(pricing_token('price_range', null, 'AED 79 - AED 2,394'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "currenciesAccepted": "AED, USD, EUR, GBP",
      "paymentAccepted": "Cash, Credit Card, Debit Card, Ziina",
      "identifier": [
        {
          "@@type": "PropertyValue",
          "propertyID": "DET Tourism License",
          "value": {!! json_encode($detLicense, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
        }
        @if(!empty($googlePlaceId))
        ,{
          "@@type": "PropertyValue",
          "propertyID": "Google Place ID",
          "value": {!! json_encode($googlePlaceId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
        }
        @endif
        @if(!empty($googleCid))
        ,{
          "@@type": "PropertyValue",
          "propertyID": "Google CID",
          "value": {!! json_encode($googleCid, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
        }
        @endif
      ],
      "hasCredential": {
        "@@type": "EducationalOccupationalCredential",
        "name": "Dubai Department of Economy and Tourism (DET) Tourism Operator License",
        "credentialCategory": "license",
        "recognizedBy": {
          "@@type": "GovernmentOrganization",
          "name": "Dubai Department of Economy and Tourism",
          "url": "https://www.dubaitourism.gov.ae"
        }
      },
      "knowsAbout": {!! json_encode($knowsAboutList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!},
      "areaServed": {!! json_encode($areaServedList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!},
      "address": {
        "@@type": "PostalAddress",
        "streetAddress": {!! json_encode($cleanStreetAddress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
        "addressLocality": "Dubai",
        "addressRegion": "Dubai",
        @if($cleanPostalCode !== '')
        "postalCode": {!! json_encode($cleanPostalCode, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
        @endif
        "addressCountry": "AE"
      },
      "geo": {
        "@@type": "GeoCoordinates",
        "latitude": {{ (float)$siteLat }},
        "longitude": {{ (float)$siteLng }}
      },
      "hasMap": {!! json_encode("https://maps.google.com/?q={$siteLat},{$siteLng}", JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "contactPoint": [
        {
          "@@type": "ContactPoint",
          "telephone": {!! json_encode($phone, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
          "contactType": "customer service",
          "areaServed": ["AE", "SA", "GB", "DE", "FR", "IT", "ES", "RU", "US"],
          "availableLanguage": ["en", "ar", "ru", "es", "it", "English", "Arabic", "Russian", "Spanish", "Italian"]
        },
        {
          "@@type": "ContactPoint",
          "telephone": {!! json_encode('+'.ltrim(preg_replace('/[^0-9]/', '', (string) $waPhone) ?: '971502456056', '+'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
          "contactType": "reservations",
          "areaServed": ["AE", "SA", "GB", "DE", "FR", "IT", "ES", "RU", "US"],
          "availableLanguage": ["en", "ar", "ru", "es", "it", "English", "Arabic", "Russian", "Spanish", "Italian"]
        }
      ],
      @if(!empty($settings['google_business_hours']))
      "openingHours": {!! json_encode(trim((string) $settings['google_business_hours']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      @else
      "openingHoursSpecification": {
        "@@type": "OpeningHoursSpecification",
        "dayOfWeek": ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"],
        "opens": "00:00",
        "closes": "23:59"
      },
      @endif
      "sameAs": {!! json_encode($sameAsLinks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
    },
    {
      "@@type": "WebSite",
      "@@id": {!! json_encode(url('/') . '#website', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "url": {!! json_encode(url('/'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "name": {!! json_encode($settings['site_name'] ?? 'Dunes Discovery Tourism', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "publisher": {
        "@@id": {!! json_encode(url('/') . '#organization', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
      },
      "potentialAction": {
        "@@type": "SearchAction",
        "target": {
          "@@type": "EntryPoint",
          "urlTemplate": {!! json_encode(localized_route('tours.search') . '?q={search_term_string}', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
        },
        "query-input": "required name=search_term_string"
      },
      "inLanguage": {!! json_encode(isset($activeLanguages) ? $activeLanguages->pluck('code')->toArray() : ['en', 'ar', 'ru', 'es', 'it'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
    },
    {
      "@@type": {!! json_encode($schemaPageType ?? 'WebPage', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "@@id": {!! json_encode($canonical . '#webpage', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "url": {!! json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "name": {!! json_encode($pageTitle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "description": {!! json_encode($pageDesc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "inLanguage": {!! json_encode($currentLocale, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
      "isPartOf": {
        "@@id": {!! json_encode(url('/') . '#website', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
      },
      "speakable": {
        "@@type": "SpeakableSpecification",
        "cssSelector": [".page-summary", ".hero-title", "h1"]
      }
    }
  ]
}
</script>
