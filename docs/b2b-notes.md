# Future Exploration Notes: B2B Travel Agency SaaS + Ancillary Rev-Share

> **Status:** Parked for post-V1 exploration. Our active V1 focus is the B2C **Visa-Aware Weekend Finder** defined in `docs/phase-0-spec.md`.

---

## Core B2B Opportunity
Instead of competing head-on with MakeMyTrip/Skyscanner for consumer ad spend, package the same AI + deterministic flight/hotel engine as a **B2B productivity & quoting SaaS for small/mid-size local travel agencies** ($49–$299/month per agency):

### Problem Agencies Face
- Clients send messy WhatsApp/voice/text inquiries (e.g., *"Need 3 tickets Dubai to Tbilisi next Thursday, 4-star hotel near center, Indian passport"*).
- Agents spend 20–45 minutes manually checking GDS/portals, checking visa rules, calculating markups, and formatting PDF/WhatsApp quotes.

### What Our Engine Could Offer Agencies (V2+)
1. **10-Second Inquiry-to-Quote Parser:** Paste a client's WhatsApp message → strict JSON extraction + deterministic visa check + live flight/hotel options.
2. **Branded Quote Generator:** Agent tweaks markup/fee deterministically → exports a clean branded **PDF quote** or **copy-ready WhatsApp summary** with one click.
3. **Ancillary Rev-Share Layer:** Automatically attach agency-attributed **eSIM (Airalo)**, **airport transfers**, **tours (Viator)**, and **travel insurance** links inside client itineraries to create high-margin ancillary revenue on top of SaaS fees.
4. **Shared FDE Architecture:** Same strict `IntentParserInterface`, `VisaEligibilityService`, `FlightProviderInterface`, and DTOs built in V1 — just adding a multi-tenant `agencies` workspace, markup rules, and PDF quote exporter.

