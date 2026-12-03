import { AIRPORTS, FX_FROM_AED, ROUTE_CATALOG, TRAVELPAYOUTS_MARKER, VISA_RULES } from './data';

const ORIGIN_KEYWORDS = [
    ['dubai', 'DXB'],
    ['dxb', 'DXB'],
    ['abu dhabi', 'AUH'],
    ['auh', 'AUH'],
    ['sharjah', 'SHJ'],
    ['shj', 'SHJ'],
    ['doha', 'DOH'],
    ['doh', 'DOH'],
    ['riyadh', 'RUH'],
    ['ruh', 'RUH'],
    ['jeddah', 'JED'],
    ['jed', 'JED'],
    ['mumbai', 'BOM'],
    ['bom', 'BOM'],
    ['delhi', 'DEL'],
    ['del', 'DEL'],
    ['london', 'LHR'],
    ['lhr', 'LHR'],
    ['singapore', 'SIN'],
    ['sin', 'SIN'],
];

const PASSPORT_KEYWORDS = [
    ['indian', 'IN'],
    ['india', 'IN'],
    ['pakistani', 'PK'],
    ['pakistan', 'PK'],
    ['filipino', 'PH'],
    ['philippines', 'PH'],
    ['emirati', 'AE'],
    ['uae', 'AE'],
    ['british', 'GB'],
    ['uk', 'GB'],
    ['american', 'US'],
    ['us passport', 'US'],
];

const TARGET_COUNTRY_KEYWORDS = [
    ['australia', 'AU', 'Australia', 'SYD'],
    ['sydney', 'AU', 'Australia', 'SYD'],
    ['melbourne', 'AU', 'Australia', 'MEL'],
    ['thailand', 'TH', 'Thailand', 'BKK'],
    ['bangkok', 'TH', 'Thailand', 'BKK'],
    ['malaysia', 'MY', 'Malaysia', 'KUL'],
    ['maldives', 'MV', 'Maldives', 'MLE'],
    ['georgia', 'GE', 'Georgia', 'TBS'],
    ['tbilisi', 'GE', 'Georgia', 'TBS'],
    ['armenia', 'AM', 'Armenia', 'EVN'],
    ['oman', 'OM', 'Oman', 'MCT'],
    ['muscat', 'OM', 'Oman', 'MCT'],
    ['baku', 'AZ', 'Azerbaijan', 'GYD'],
    ['azerbaijan', 'AZ', 'Azerbaijan', 'GYD'],
    ['uzbekistan', 'UZ', 'Uzbekistan', 'TAS'],
    ['vietnam', 'VN', 'Vietnam', 'SGN'],
    ['japan', 'JP', 'Japan', 'NRT'],
    ['tokyo', 'JP', 'Japan', 'NRT'],
    ['france', 'FR', 'France', 'CDG'],
    ['paris', 'FR', 'France', 'CDG'],
    ['uk', 'GB', 'United Kingdom', 'LHR'],
    ['united kingdom', 'GB', 'United Kingdom', 'LHR'],
    ['usa', 'US', 'United States', 'JFK'],
    ['america', 'US', 'United States', 'JFK'],
    ['turkey', 'TR', 'Turkey', 'IST'],
    ['switzerland', 'CH', 'Switzerland', 'ZRH'],
    ['italy', 'IT', 'Italy', 'FCO'],
    ['spain', 'ES', 'Spain', 'BCN'],
    ['sri lanka', 'LK', 'Sri Lanka', 'CMB'],
    ['bali', 'ID', 'Indonesia', 'DPS'],
    ['indonesia', 'ID', 'Indonesia', 'DPS'],
    ['jordan', 'JO', 'Jordan', 'AMM'],
    ['kazakhstan', 'KZ', 'Kazakhstan', 'ALA'],
    ['bahrain', 'BH', 'Bahrain', 'BAH'],
    ['singapore', 'SG', 'Singapore', 'SIN'],
];

export function nextFridayDate() {
    const now = new Date();
    const day = now.getDay();
    const diff = (5 - day + 7) % 7 || 7;
    const friday = new Date(now.getFullYear(), now.getMonth(), now.getDate() + diff);
    return friday.toISOString().slice(0, 10);
}

export function addDays(dateStr, days) {
    const d = new Date(`${dateStr}T00:00:00`);
    d.setDate(d.getDate() + days);
    return d.toISOString().slice(0, 10);
}

export function parseNaturalQuery(raw) {
    const lower = String(raw || '').toLowerCase();

    let originIata = 'DXB';
    for (const [kw, iata] of ORIGIN_KEYWORDS) {
        const re = new RegExp(`\\b${kw}\\b`, 'i');
        if (re.test(lower)) {
            originIata = iata;
            break;
        }
    }

    let passportCountry = 'IN';
    for (const [kw, code] of PASSPORT_KEYWORDS) {
        const re = new RegExp(`\\b${kw}\\b`, 'i');
        if (re.test(lower)) {
            passportCountry = code;
            break;
        }
    }

    let tripDays = 3;
    const daysMatch = lower.match(/(\d+)\s*(days?|nights?)/i);
    if (daysMatch) {
        tripDays = Math.min(30, Math.max(1, Number(daysMatch[1])));
    }

    let budgetAmount = 1500;
    let budgetCurrency = 'AED';
    const budgetMatch = lower.match(/(?:under|below|budget|max|around)?\s*(\d{2,6})\s*(aed|usd|inr|gbp|eur|\$|€|£)?/i);
    if (budgetMatch) {
        const val = Number(budgetMatch[1]);
        if (val >= 50) {
            budgetAmount = val;
        }
        const curRaw = (budgetMatch[2] || '').toUpperCase();
        if (curRaw === '$') budgetCurrency = 'USD';
        else if (curRaw === '€') budgetCurrency = 'EUR';
        else if (curRaw === '£') budgetCurrency = 'GBP';
        else if (['AED', 'USD', 'INR', 'GBP', 'EUR'].includes(curRaw)) budgetCurrency = curRaw;
    } else if (/\busd\b|\$/i.test(lower)) {
        budgetCurrency = 'USD';
    } else if (/\binr\b/i.test(lower)) {
        budgetCurrency = 'INR';
    } else if (/\bgbp\b|£/i.test(lower)) {
        budgetCurrency = 'GBP';
    } else if (/\beur\b|€/i.test(lower)) {
        budgetCurrency = 'EUR';
    }

    let visaPreference = 'any_eligible';
    if (/visa[\s-]*free/i.test(lower)) {
        visaPreference = 'visa_free';
    } else if (/visa[\s-]*on[\s-]*arrival|\bvoa\b/i.test(lower)) {
        visaPreference = 'visa_on_arrival';
    } else if (/\be[\s-]*visa\b/i.test(lower)) {
        visaPreference = 'evisa';
    }

    const directOnly = /non[\s-]*stop|direct/i.test(lower);

    let workingPax = lower;
    let children = 0;
    const ageChildRe = /\b\d+\s*[-]?\s*(?:yrs?|years?|yo|y\/o|months?|mos?)(?:\s*[-]?\s*old)?\s*(?:child|kid|toddler|infant|baby)\b/gi;
    const ageChildMatches = workingPax.match(ageChildRe);
    if (ageChildMatches) {
        children += ageChildMatches.length;
        workingPax = workingPax.replace(ageChildRe, ' ');
    }
    const countedChildRe = /\b(\d+)\s*(?:children|child|kids?|toddlers?|infants?|babies|baby)\b/gi;
    for (const m of workingPax.matchAll(countedChildRe)) {
        children += Number(m[1]) || 0;
    }
    workingPax = workingPax.replace(countedChildRe, ' ');
    const singleChildMatches = workingPax.match(/\b(?:and|with|\+|a|an)\s+(?:child|kid|toddler|infant|baby)\b/gi);
    if (singleChildMatches) {
        children += singleChildMatches.length;
    }

    let passengers = 1;
    const paxMatch = workingPax.match(/\b(\d+)\s*(?:adults?|passengers?|travelers?|travellers?|people|persons|pax)\b/i);
    const familyMatch = workingPax.match(/\b(?:family|group)\s+of\s+(\d+)\b/i);
    if (paxMatch) {
        passengers = Math.min(9, Math.max(1, Number(paxMatch[1]) + children));
    } else if (familyMatch) {
        passengers = Math.min(9, Math.max(1, Number(familyMatch[1])));
    } else if (/\bcouple\b/i.test(workingPax)) {
        passengers = Math.min(9, Math.max(1, 2 + children));
    } else if (children > 0) {
        passengers = Math.min(9, Math.max(1, 1 + children));
    }

    let targetCountry = null;
    for (const [kw, code] of TARGET_COUNTRY_KEYWORDS) {
        const re = new RegExp(`\\b${kw}\\b`, 'i');
        if (re.test(lower)) {
            targetCountry = code;
            break;
        }
    }

    const departDate = nextFridayDate();
    return {
        originIata,
        passportCountry,
        departDate,
        returnDate: addDays(departDate, tripDays),
        tripDays,
        budgetAmount,
        budgetCurrency,
        visaPreference,
        directOnly,
        passengers,
        targetCountry,
        parserUsed: 'deterministic_client',
        hadFallback: false,
    };
}

function buildAffiliateLinks(offer, subId) {
    const depCompact = offer.departDate.slice(8, 10) + offer.departDate.slice(5, 7);
    const retCompact = offer.returnDate.slice(8, 10) + offer.returnDate.slice(5, 7);
    const marker = TRAVELPAYOUTS_MARKER;

    const flight = `https://www.aviasales.com/search/${offer.originIata}${depCompact}${offer.destinationIata}${retCompact}1?marker=${encodeURIComponent(marker)}&sub_id=${encodeURIComponent(subId)}`;
    const hotel = `https://search.hotellook.com/?destination=${encodeURIComponent(offer.destinationCity)}&checkIn=${encodeURIComponent(offer.departDate)}&checkOut=${encodeURIComponent(offer.returnDate)}&marker=${encodeURIComponent(marker)}&sub_id=${encodeURIComponent(subId)}`;
    const esim = `https://www.airalo.com/?utm_source=travelpayouts&country=${encodeURIComponent(offer.destinationCountry)}&marker=${encodeURIComponent(marker)}&sub_id=${encodeURIComponent(subId)}`;
    const activity = `https://www.viator.com/searchResults/all?text=${encodeURIComponent(offer.destinationCity)}&marker=${encodeURIComponent(marker)}&sub_id=${encodeURIComponent(subId)}`;

    return { flight, hotel, esim, activity };
}

function buildOffer(originIata, destAirport, intent) {
    const meta = ROUTE_CATALOG[destAirport.iata] || {
        priceAed: 1450,
        airline: 'Partner Airline',
        transfers: 1,
        duration: 300,
    };
    const fx = FX_FROM_AED[intent.budgetCurrency] || 1.0;
    const originMultiplier = ['DXB', 'AUH', 'SHJ', 'DOH'].includes(originIata) ? 1.0 : 1.15;
    const price = Math.round(meta.priceAed * originMultiplier * intent.passengers * fx);

    return {
        originIata,
        destinationIata: destAirport.iata,
        destinationCity: destAirport.city,
        destinationCountry: destAirport.countryName,
        departDate: intent.departDate,
        returnDate: intent.returnDate,
        price,
        currency: intent.budgetCurrency,
        airline: meta.airline,
        transfers: meta.transfers,
        durationMinutes: meta.duration,
        hours: Math.floor(meta.duration / 60),
        mins: meta.duration % 60,
    };
}

export function runClientSearch(intent, rawQuery = '') {
    const startMs = performance.now();
    const airportMap = new Map(AIRPORTS.map((a) => [a.iata, a]));
    const originAirport = airportMap.get(intent.originIata) || airportMap.get('DXB');
    const allowedStatuses =
        intent.visaPreference === 'any_eligible'
            ? ['visa_free', 'visa_on_arrival', 'evisa']
            : [intent.visaPreference];

    const matchingRules = VISA_RULES.filter(
        (r) => r.passport === intent.passportCountry && allowedStatuses.includes(r.status),
    );

    const eligibleRules = matchingRules.filter((r) => {
        const destAirport = airportMap.get(r.iata);
        if (!destAirport) return false;
        if (originAirport && destAirport.countryCode === originAirport.countryCode) return false;
        return r.iata !== intent.originIata;
    });

    const recommendations = [];
    for (const rule of eligibleRules) {
        const destAirport = airportMap.get(rule.iata);
        const offer = buildOffer(intent.originIata, destAirport, intent);
        if (intent.directOnly && offer.transfers > 0) {
            continue;
        }
        const fitsBudget = intent.budgetAmount == null ? true : offer.price <= intent.budgetAmount;
        recommendations.push({
            offer,
            visaRule: rule,
            fitsBudget,
            links: buildAffiliateLinks(offer, `ghpages_${intent.passportCountry}_${rule.iata}`),
        });
    }

    recommendations.sort((a, b) => {
        if (a.fitsBudget !== b.fitsBudget) return a.fitsBudget ? -1 : 1;
        return a.offer.price - b.offer.price;
    });

    let targetCheck = null;
    if (intent.targetCountry) {
        const targetMeta = TARGET_COUNTRY_KEYWORDS.find(([, code]) => code === intent.targetCountry);
        const rule = VISA_RULES.find(
            (r) => r.passport === intent.passportCountry && r.countryCode === intent.targetCountry,
        );
        const destAirport = rule ? airportMap.get(rule.iata) : (targetMeta ? airportMap.get(targetMeta[3]) : null);
        const status = rule ? rule.status : 'unknown';
        const eligible = ['visa_free', 'visa_on_arrival', 'evisa'].includes(status);
        const offer = destAirport ? buildOffer(intent.originIata, destAirport, intent) : null;
        targetCheck = {
            countryCode: intent.targetCountry,
            countryName: destAirport?.countryName || targetMeta?.[2] || intent.targetCountry,
            known: Boolean(rule),
            eligible,
            status,
            notes: rule?.notes || null,
            verifiedAt: rule?.verifiedAt || null,
            sourceUrl: rule?.sourceUrl || null,
            offer,
            links: offer ? buildAffiliateLinks(offer, `ghpages_target_${offer.destinationIata}`) : {},
        };
    }

    const latencyMs = Math.max(2, Math.round(performance.now() - startMs));
    recordSearchTelemetry(rawQuery || `${intent.originIata} ${intent.passportCountry} ${intent.tripDays}d`, intent, recommendations.length, latencyMs);

    return {
        intent,
        recommendations,
        eligibleCount: eligibleRules.length,
        targetCheck,
        latencyMs,
        providerUsed: 'github_pages_catalog',
    };
}

const STORAGE_KEY_SEARCHES = 'fw_pages_searches_v1';
const STORAGE_KEY_CLICKS = 'fw_pages_clicks_v1';

export function recordSearchTelemetry(rawQuery, intent, resultsCount, latencyMs) {
    try {
        const list = JSON.parse(localStorage.getItem(STORAGE_KEY_SEARCHES) || '[]');
        list.unshift({
            id: (list[0]?.id || 0) + 1,
            rawQuery,
            parserUsed: intent.parserUsed,
            providerUsed: 'static_catalog',
            resultsCount,
            latencyMs,
            hadFallback: false,
            errorCode: '—',
        });
        localStorage.setItem(STORAGE_KEY_SEARCHES, JSON.stringify(list.slice(0, 15)));
    } catch {
        // Ignore storage quota errors
    }
}

export function recordClickTelemetry(origin, dest, vertical, partner) {
    try {
        const list = JSON.parse(localStorage.getItem(STORAGE_KEY_CLICKS) || '[]');
        list.unshift({
            origin,
            dest,
            vertical,
            partner,
            marker: TRAVELPAYOUTS_MARKER,
            subId: `ghpages_${dest}_${vertical}`,
            clickedAt: new Date().toLocaleTimeString(),
        });
        localStorage.setItem(STORAGE_KEY_CLICKS, JSON.stringify(list.slice(0, 15)));
    } catch {
        // Ignore storage quota errors
    }
}

export function readTelemetrySnapshot() {
    try {
        const searches = JSON.parse(localStorage.getItem(STORAGE_KEY_SEARCHES) || '[]');
        const clicks = JSON.parse(localStorage.getItem(STORAGE_KEY_CLICKS) || '[]');
        const totalSearches = searches.length;
        const avgLatency = totalSearches
            ? Math.round(searches.reduce((sum, s) => sum + (s.latencyMs || 0), 0) / totalSearches)
            : 0;
        const searchesWithResults = searches.filter((s) => s.resultsCount > 0).length;
        const ctr = totalSearches ? Math.round((clicks.length / totalSearches) * 100) : 0;

        const byVertical = { flight: 0, hotel: 0, esim: 0, activity: 0 };
        clicks.forEach((c) => {
            if (byVertical[c.vertical] !== undefined) byVertical[c.vertical] += 1;
        });

        return {
            totalSearches,
            avgLatency,
            totalClicks: clicks.length,
            searchesWithResults,
            ctr,
            byVertical,
            recentSearches: searches,
            recentClicks: clicks,
        };
    } catch {
        return {
            totalSearches: 0,
            avgLatency: 0,
            totalClicks: 0,
            searchesWithResults: 0,
            ctr: 0,
            byVertical: { flight: 0, hotel: 0, esim: 0, activity: 0 },
            recentSearches: [],
            recentClicks: [],
        };
    }
}

