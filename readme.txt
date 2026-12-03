=== Satellite Pass Predictor ===
Contributors: Marcus Hazel-McGown - MM0ZIF - https://mm0zif.radio
Tags: amateur radio, satellite, passes, TLE, SGP4
Requires at least: 6.0
Tested up to: 7.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Predicts amateur satellite passes over your station. Use the shortcode [sat_passes].

== Description ==

Satellite Pass Predictor shows upcoming passes of the amateur satellites you track — when each one rises, when it is highest, when it sets, how long it is up, and which way it is travelling — plus the uplink and downlink frequencies for each one.

How it works:

* Your server fetches two-line element sets (TLEs) from CelesTrak's amateur catalogue and caches them for 6 hours (with the last good copy kept as a fallback).
* The pass maths runs in the visitor's browser with satellite.js (SGP4), so the server does no orbit propagation and the times shown use the visitor's own clock and time zone.
* AOS, closest approach and LOS times are refined by interpolation between the 30-second samples, so they are good to a few seconds.

Use the shortcode on any page or post:

`[sat_passes]`

Attributes, which override the settings for that one page:

* `days="3"` — how many days ahead to predict (1–7).
* `min_elev="10"` — passes below this elevation are not shown.
* `sats="25544,27607"` — only these NORAD IDs.

Settings (Settings > Satellite Passes) cover your station location (latitude, longitude, height), the defaults for days and minimum elevation, the TLE feed URL, and the satellite table — enable or disable each satellite, and edit its frequencies and notes. A blank row lets you add a satellite; it only predicts if its NORAD ID appears in the CelesTrak amateur feed.

Frequencies in the default list were verified against the SatNOGS database (db.satnogs.org) on 2026-12-03:

* ISS (25544) — FM voice, up 145.200 (Region 1), down 145.800. APRS digipeater 145.825; SSTV on 145.800 during events.
* SO-50 (27607) — FM voice, up 145.850 with 67.0 Hz CTCSS, down 436.795.
* AO-91 (43017) — FM voice, up 435.250, down 145.960. No CTCSS tone needed any longer.
* RS-44 (44909) — SSB linear transponder (inverting), up 145.935–145.965 LSB, down 435.610–435.640 USB. Passband follows the AMSAT-published figures.
* FO-29 (24278) — SSB linear transponder (inverting), up 145.900–146.000 LSB, down 435.800–435.900 USB.
* AO-73 (39444) — SSB linear transponder (inverting), up 435.130–435.150 LSB, down 145.950–145.970 USB.

Deliberately not included: AO-92, which SatNOGS records as inactive ("Satellite decayed"), and IO-117 (GREENCUBE), whose digipeater is silent and for which SatNOGS shows only inactive telemetry transmitters.

== Installation ==

1. Upload the `sat-passes` folder to `/wp-content/plugins/` and activate it, or install the zip from Plugins > Add New > Upload Plugin.
2. Go to Settings > Satellite Passes and check the station location (defaults to Marybank, Isle of Lewis: 58.21, −6.39).
3. Put `[sat_passes]` on a page.

== Frequently Asked Questions ==

= The times look wrong. =
The times are shown in the visitor's local time, with a UTC column beside them. If the TLEs are stale (the footer says so), use "Refresh orbital data now" in Settings > Satellite Passes. TLEs older than a few days drift noticeably for low satellites like the ISS.

= A satellite has no passes listed. =
Either it genuinely does not rise above your minimum elevation in the window, or its TLE is missing from the CelesTrak reply. Check Settings > Satellite Passes for the fetch status.

= Can I add a satellite? =
Yes — add a row in Settings > Satellite Passes with its name and NORAD catalogue number. It will predict as soon as CelesTrak's amateur feed carries its TLE.

== Changelog ==

= 1.0.0 =
* First release. Six verified satellites, CelesTrak TLEs cached 6 hours, browser-side SGP4 pass prediction with interpolated AOS/TCA/LOS, local time and UTC columns, settings page with editable satellite table.

== Credits ==

* Orbital data: CelesTrak (https://celestrak.org), TLEs courtesy of the U.S. Space Force's 18th Space Defense Squadron data distributed by CelesTrak.
* Orbit maths: satellite.js by Shashwat Kandadai (MIT licence), https://github.com/shashwatak/satellite-js
* Frequencies: SatNOGS database (https://db.satnogs.org) and AMSAT (https://www.amsat.org).
