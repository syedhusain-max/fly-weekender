import '../resources/css/app.css';
import Alpine from 'alpinejs';
import { initFlightGlobe } from '../resources/js/globe-scene';
import { bindInteractiveCards, initAppleMotion } from '../resources/js/motion';
import { AIRPORTS, PASSPORTS, POPULAR_LANDING_ROUTES, RENDER_DEPLOY_URL, SAMPLE_QUERIES } from './data';
import { addDays, nextFridayDate, parseNaturalQuery, readTelemetrySnapshot, recordClickTelemetry, runClientSearch } from './engine';

window.flyWeekenderPages = () => ({
    view: 'finder',
    query: '',
    showEditor: false,
    showGlobeOnResults: false,
    result: null,
    sampleQueries: SAMPLE_QUERIES,
    promptCards: [
        { title: 'Dubai, Indian passport', meta: '3 days next weekend, 1,500 AED', query: SAMPLE_QUERIES[0] },
        { title: 'Abu Dhabi, Pakistani passport', meta: 'Non-stop, 4 days, under 1,800 AED', query: SAMPLE_QUERIES[1] },
        { title: 'Dubai, Filipino passport', meta: 'Visa-free, 3 days, under 1,600 AED', query: SAMPLE_QUERIES[2] },
        { title: 'Riyadh, British passport', meta: '3 days off, 2 adults, 2,000 AED', query: SAMPLE_QUERIES[3] },
    ],
    popularRoutes: POPULAR_LANDING_ROUTES,
    popularOrigins: AIRPORTS.filter((a) => a.isPopularOrigin),
    passports: PASSPORTS,
    renderDeployUrl: RENDER_DEPLOY_URL,
    telemetry: readTelemetrySnapshot(),
    manual: {
        originIata: 'DXB',
        passportCountry: 'IN',
        departDate: nextFridayDate(),
        tripDays: 3,
        budgetAmount: 1500,
        budgetCurrency: 'AED',
        visaPreference: 'any_eligible',
        passengers: 1,
        directOnly: false,
    },

    resizeInput(el) {
        if (!el) return;
        el.style.height = 'auto';
        el.style.height = `${Math.min(el.scrollHeight, 128)}px`;
    },

    init() {
        this.$nextTick(() => {
            initAppleMotion();
            initFlightGlobe();
        });
    },

    goHome() {
        this.view = 'finder';
        this.result = null;
        this.query = '';
        this.showEditor = false;
        window.dispatchEvent(
            new CustomEvent('globe:update', {
                detail: {
                    origin: this.manual.originIata,
                    routes: [
                        { iata: 'MCT', city: 'Muscat', status: 'visa_free' },
                        { iata: 'TBS', city: 'Tbilisi', status: 'evisa' },
                        { iata: 'MLE', city: 'Male', status: 'visa_on_arrival' },
                        { iata: 'BKK', city: 'Bangkok', status: 'visa_free' },
                        { iata: 'GYD', city: 'Baku', status: 'evisa' },
                        { iata: 'EVN', city: 'Yerevan', status: 'visa_on_arrival' },
                        { iata: 'ALA', city: 'Almaty', status: 'visa_free' },
                        { iata: 'KUL', city: 'Kuala Lumpur', status: 'visa_free' },
                    ],
                },
            }),
        );
    },

    pickSample(text) {
        this.query = text;
        this.runQuery();
    },

    runQuery() {
        const trimmed = String(this.query || '').trim();
        if (!trimmed) {
            return;
        }
        const intent = parseNaturalQuery(trimmed);
        this.manual = {
            originIata: intent.originIata,
            passportCountry: intent.passportCountry,
            departDate: intent.departDate,
            tripDays: intent.tripDays,
            budgetAmount: intent.budgetAmount,
            budgetCurrency: intent.budgetCurrency,
            visaPreference: intent.visaPreference,
            passengers: intent.passengers,
            directOnly: intent.directOnly,
        };
        this.applyResult(runClientSearch(intent, trimmed));
    },

    runManual() {
        const intent = {
            originIata: this.manual.originIata,
            passportCountry: this.manual.passportCountry,
            departDate: this.manual.departDate || nextFridayDate(),
            returnDate: addDays(this.manual.departDate || nextFridayDate(), Number(this.manual.tripDays) || 3),
            tripDays: Math.min(30, Math.max(1, Number(this.manual.tripDays) || 3)),
            budgetAmount: Number(this.manual.budgetAmount) || null,
            budgetCurrency: this.manual.budgetCurrency || 'AED',
            visaPreference: this.manual.visaPreference || 'any_eligible',
            passengers: Math.min(9, Math.max(1, Number(this.manual.passengers) || 1)),
            directOnly: Boolean(this.manual.directOnly),
            targetCountry: null,
            parserUsed: 'manual',
            hadFallback: false,
        };
        this.applyResult(runClientSearch(intent, this.query || `Manual ${intent.originIata} (${intent.passportCountry})`));
    },

    runPreset(originIata, passportCountry) {
        this.manual.originIata = originIata;
        this.manual.passportCountry = passportCountry;
        this.query = `Weekend trips from ${originIata} for ${passportCountry} passport`;
        this.runManual();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },

    applyResult(nextResult) {
        this.result = nextResult;
        this.view = 'finder';
        this.telemetry = readTelemetrySnapshot();

        const globeRoutes = nextResult.recommendations.map((rec) => ({
            iata: rec.offer.destinationIata,
            city: rec.offer.destinationCity,
            status: rec.visaRule.status,
        }));
        if (nextResult.targetCheck?.offer) {
            globeRoutes.push({
                iata: nextResult.targetCheck.offer.destinationIata,
                city: nextResult.targetCheck.offer.destinationCity,
                status: nextResult.targetCheck.status,
            });
        }

        window.dispatchEvent(
            new CustomEvent('globe:update', {
                detail: { origin: nextResult.intent.originIata, routes: globeRoutes },
            }),
        );

        this.$nextTick(() => {
            bindInteractiveCards();
        });
    },

    openTelemetry() {
        this.telemetry = readTelemetrySnapshot();
        this.view = 'telemetry';
    },

    trackClick(offer, vertical, partner) {
        recordClickTelemetry(offer.originIata, offer.destinationIata, vertical, partner);
        this.telemetry = readTelemetrySnapshot();
    },

    statusLabel(status) {
        switch (status) {
            case 'visa_free':
                return 'Visa-Free';
            case 'visa_on_arrival':
                return 'Visa on Arrival';
            case 'evisa':
                return 'eVisa';
            case 'visa_required':
                return 'Advance Visa Required';
            default:
                return 'Check Embassy Rules';
        }
    },

    visaBadgeClass(status) {
        if (status === 'visa_free') return 'bg-success-tint text-success';
        if (status === 'visa_on_arrival') return 'bg-info-tint text-info';
        return 'bg-warning-tint text-warning';
    },

    targetBadgeClass(tc) {
        if (tc.eligible) return 'bg-success-tint text-success';
        if (tc.known) return 'bg-error-tint text-error';
        return 'bg-warning-tint text-warning';
    },

    targetHeadline(tc, passport) {
        if (tc.eligible) {
            return `Yes \u2014 ${tc.countryName} (${tc.countryCode}) is ${this.statusLabel(tc.status)} for ${passport} Passports`;
        }
        if (tc.known) {
            return `Advance Visa Required for ${tc.countryName} (${tc.countryCode})`;
        }
        return `Visa Rules Not Yet Curated for ${tc.countryName} (${tc.countryCode})`;
    },
});

window.Alpine = Alpine;
Alpine.start();

