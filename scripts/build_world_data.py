#!/usr/bin/env python3
"""Build trimmed world reference data for Fly-Weekender.

Sources (open data):
  - Passport Index dataset (MIT): https://github.com/ilyankou/passport-index-dataset
  - OurAirports (public domain): https://ourairports.com/data/
  - mledoze/countries (ODbL): https://github.com/mledoze/countries

Usage: python3 scripts/build_world_data.py /path/to/raw_dir
Raw dir must contain passport.csv, airports.csv, countries.json.
"""
import csv
import json
import math
import os
import sys

SUPPORTED_PASSPORTS = [
    'IN', 'PK', 'PH', 'EG', 'JO', 'LB', 'BD', 'NP', 'LK',
    'AE', 'SA', 'QA', 'KW', 'GB', 'US', 'CA', 'ZA', 'NG',
]

raw = sys.argv[1]
root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
out_dir = os.path.join(root, 'database', 'data')
os.makedirs(out_dir, exist_ok=True)

countries = json.load(open(os.path.join(raw, 'countries.json'), encoding='utf-8'))
by_code = {c['cca2']: c for c in countries}

# --- Airports: large/medium with scheduled service and an IATA code ---
airports = []
with open(os.path.join(raw, 'airports.csv'), encoding='utf-8') as fh:
    for row in csv.DictReader(fh):
        iata = (row['iata_code'] or '').strip().upper()
        if len(iata) != 3 or not iata.isalpha():
            continue
        if row['type'] not in ('large_airport', 'medium_airport'):
            continue
        if row['scheduled_service'] != 'yes':
            continue
        cc = row['iso_country'].strip().upper()
        if cc not in by_code:
            continue
        airports.append({
            'iata': iata,
            'name': row['name'].strip(),
            'city': (row['municipality'] or row['name']).split(',')[0].strip(),
            'country_code': cc,
            'lat': round(float(row['latitude_deg']), 4),
            'lon': round(float(row['longitude_deg']), 4),
            'type': 'large' if row['type'] == 'large_airport' else 'medium',
        })

# de-duplicate IATA (keep large first)
airports.sort(key=lambda a: (a['iata'], a['type'] != 'large'))
seen = set()
unique_airports = []
for a in airports:
    if a['iata'] in seen:
        continue
    seen.add(a['iata'])
    unique_airports.append(a)
airports = unique_airports

by_country = {}
for a in airports:
    by_country.setdefault(a['country_code'], []).append(a)


def dist(lat1, lon1, lat2, lon2):
    p = math.pi / 180
    h = (math.sin((lat2 - lat1) * p / 2) ** 2
         + math.cos(lat1 * p) * math.cos(lat2 * p) * math.sin((lon2 - lon1) * p / 2) ** 2)
    return 12742 * math.asin(math.sqrt(h))


def primary_airport(code, country):
    options = by_country.get(code, [])
    if not options:
        return None
    capitals = [c.lower() for c in country.get('capital', [])]
    larges = [a for a in options if a['type'] == 'large']
    pool = larges or options
    for a in pool:
        city = a['city'].lower()
        if any(cap and (cap == city or cap in city or city in cap) for cap in capitals):
            return a['iata']
    for a in options:
        city = a['city'].lower()
        if any(cap and (cap == city or cap in city) for cap in capitals):
            return a['iata']
    lat, lon = (country.get('latlng') or [0, 0])[:2]
    pool.sort(key=lambda a: dist(lat, lon, a['lat'], a['lon']))
    return pool[0]['iata']


# Curated primary hubs where capital != main tourist/international gateway
PRIMARY_OVERRIDES = {
    'AE': 'DXB', 'SA': 'JED', 'IN': 'BOM', 'TR': 'IST', 'AU': 'SYD', 'US': 'JFK',
    'GB': 'LHR', 'CN': 'PEK', 'JP': 'NRT', 'NZ': 'AKL', 'CA': 'YYZ', 'BR': 'GRU',
    'ZA': 'JNB', 'VN': 'SGN', 'ID': 'DPS', 'MA': 'RAK', 'CH': 'ZRH', 'IT': 'FCO',
    'ES': 'BCN', 'NG': 'LOS', 'PK': 'KHI', 'TZ': 'ZNZ', 'KZ': 'ALA', 'EG': 'CAI',
    'PH': 'MNL', 'TH': 'BKK', 'MY': 'KUL', 'LK': 'CMB', 'MV': 'MLE', 'OM': 'MCT',
    'GE': 'TBS', 'AM': 'EVN', 'AZ': 'GYD', 'UZ': 'TAS', 'BH': 'BAH', 'QA': 'DOH',
    'JO': 'AMM', 'CY': 'LCA', 'AL': 'TIA', 'RS': 'BEG', 'CZ': 'PRG', 'FR': 'CDG',
    'KE': 'NBO', 'MX': 'CUN', 'BO': 'VVI', 'EC': 'UIO', 'MU': 'MRU', 'SC': 'SEZ',
}

world_countries = []
for code, c in sorted(by_code.items()):
    primary = PRIMARY_OVERRIDES.get(code) or primary_airport(code, c)
    if primary and primary not in seen:
        primary = primary_airport(code, c)
    demonyms = sorted({v.lower() for v in (c.get('demonyms', {}).get('eng', {}) or {}).values() if v})
    alts = sorted({
        s for s in [c['name']['common'], c['name']['official'], *c.get('altSpellings', [])]
        if s and len(s) > 3 and not s.isupper()
    })
    world_countries.append({
        'code': code,
        'name': c['name']['common'],
        'names': alts,
        'demonyms': demonyms,
        'capital': (c.get('capital') or [None])[0],
        'region': c.get('subregion') or c.get('region'),
        'lat': round((c.get('latlng') or [0, 0])[0], 4),
        'lon': round((c.get('latlng') or [0, 0])[1], 4),
        'primary_iata': primary,
    })

json.dump(world_countries, open(os.path.join(out_dir, 'world_countries.json'), 'w', encoding='utf-8'),
          ensure_ascii=False, indent=0)

with open(os.path.join(out_dir, 'world_airports.csv'), 'w', newline='', encoding='utf-8') as fh:
    w = csv.writer(fh)
    w.writerow(['iata', 'name', 'city', 'country_code', 'lat', 'lon', 'type'])
    for a in sorted(airports, key=lambda a: a['iata']):
        w.writerow([a['iata'], a['name'], a['city'], a['country_code'], a['lat'], a['lon'], a['type']])

with open(os.path.join(raw, 'passport.csv'), encoding='utf-8') as fh, \
        open(os.path.join(out_dir, 'passport_rules.csv'), 'w', newline='', encoding='utf-8') as out:
    w = csv.writer(out)
    w.writerow(['passport', 'destination', 'requirement'])
    for row in csv.DictReader(fh):
        if row['Passport'] in SUPPORTED_PASSPORTS and row['Destination'] in by_code:
            w.writerow([row['Passport'], row['Destination'], row['Requirement'].strip()])

missing = [c['code'] for c in world_countries if not c['primary_iata']]
print(f"countries={len(world_countries)} airports={len(airports)} without_airport={len(missing)}")
print('sample:', {c['code']: c['primary_iata'] for c in world_countries if c['code'] in ('ZW', 'NZ', 'IT', 'CA', 'CN', 'JP', 'KE', 'BR')})
