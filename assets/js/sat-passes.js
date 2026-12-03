/**
 * Satellite Pass Predictor — front end.
 *
 * All pass maths runs here, in the visitor's browser, using satellite.js
 * (SGP4). The server only supplies TLEs and settings via SatPassesData.
 *
 * The file is written so the core (computePasses) can also be required
 * from Node for testing: `global.satellite = require('satellite.js')`
 * before requiring this file. DOM work only happens when `document`
 * exists.
 */
(function (root) {
	'use strict';

	var satellite = root.satellite || null;

	var STEP_SECONDS = 30;

	function deg2rad(deg) {
		return (deg * Math.PI) / 180;
	}

	function rad2deg(rad) {
		return (rad * 180) / Math.PI;
	}

	function normAz(rad) {
		var twoPi = 2 * Math.PI;
		rad = rad % twoPi;
		return rad < 0 ? rad + twoPi : rad;
	}

	/**
	 * Azimuth interpolation that handles the 0/360 wrap: pull the second
	 * angle next to the first before interpolating.
	 */
	function interpAz(az0, az1, frac) {
		var twoPi = 2 * Math.PI;
		while (az1 - az0 > Math.PI) {
			az1 -= twoPi;
		}
		while (az1 - az0 < -Math.PI) {
			az1 += twoPi;
		}
		return normAz(az0 + frac * (az1 - az0));
	}

	/**
	 * Parabolic refinement of the time of closest approach from the three
	 * elevation samples around the maximum. Returns { timeMs, maxEl }.
	 */
	function refineTca(tMs, elPrev, elMax, elNext, stepMs) {
		if (elNext === null || elNext === undefined) {
			return { timeMs: tMs, maxEl: elMax };
		}
		var denom = elPrev - 2 * elMax + elNext;
		if (denom === 0) {
			return { timeMs: tMs, maxEl: elMax };
		}
		var offset = 0.5 * (elPrev - elNext) / denom;
		if (offset > 1 || offset < -1) {
			return { timeMs: tMs, maxEl: elMax };
		}
		return {
			timeMs: tMs + offset * stepMs,
			maxEl: elMax - 0.25 * (elPrev - elNext) * offset,
		};
	}

	/**
	 * Find every pass of one satellite over the observer in [startMs, endMs].
	 *
	 * @param {object} satrec      satellite.js satrec from twoline2satrec.
	 * @param {object} observerGd  { latitude, longitude (radians), height (km) }.
	 * @param {number} startMs     Window start, epoch ms.
	 * @param {number} endMs       Window end, epoch ms.
	 * @param {number} minElDeg    Minimum elevation in degrees.
	 * @return {object[]} Passes: { aos, tca, maxEl, los, aosAz, losAz, maxElAz, inProgress, openEnded }.
	 *                   Times are epoch ms; azimuths are degrees. los is null
	 *                   when the pass runs past the end of the window.
	 */
	function computePasses(satrec, observerGd, startMs, endMs, minElDeg, stepSec) {
		if (!satellite) {
			throw new Error('satellite.js is not loaded');
		}
		var stepMs = (stepSec || STEP_SECONDS) * 1000;
		var passes = [];
		var open = null;
		var prev = null; // { t, el, az }

		for (var t = startMs; t <= endMs; t += stepMs) {
			var date = new Date(t);
			var pv = satellite.propagate(satrec, date);
			if (!pv || !pv.position) {
				prev = null;
				continue;
			}
			// satellite.js v5 has no eciToLookAngles: go ECI -> ECF via GMST,
			// then ecfToLookAngles takes the observer in geodetic coords.
			var gmst = satellite.gstime(date);
			var positionEcf = satellite.eciToEcf(pv.position, gmst);
			var look = satellite.ecfToLookAngles(observerGd, positionEcf);
			var el = rad2deg(look.elevation);
			var az = rad2deg(normAz(look.azimuth));

			if (open) {
				// Track the highest point, keeping its neighbours for refinement.
				if (el > open.maxEl) {
					open.maxEl = el;
					open.tca = t;
					open.maxElAz = az;
					open.elPrev = prev ? prev.el : el;
					open.elNext = null;
				} else if (open.tca === t - stepMs && open.elNext === null) {
					open.elNext = el;
				}
			}

			if (prev && !open && prev.el < minElDeg && el >= minElDeg) {
				// Rising crossing between prev and now.
				var fracUp = (minElDeg - prev.el) / (el - prev.el);
				open = {
					aos: prev.t + fracUp * stepMs,
					aosAz: interpAz(deg2rad(prev.az), deg2rad(az), fracUp) * 180 / Math.PI,
					tca: t,
					maxEl: el,
					maxElAz: az,
					elPrev: prev.el,
					elNext: null,
					inProgress: false,
					openEnded: false,
				};
			} else if (!prev && el >= minElDeg && t === startMs) {
				// Already above the horizon at the start of the window.
				open = {
					aos: startMs,
					aosAz: az,
					tca: t,
					maxEl: el,
					maxElAz: az,
					elPrev: el,
					elNext: null,
					inProgress: true,
					openEnded: false,
				};
			}

			if (open && prev && prev.el >= minElDeg && el < minElDeg) {
				// Setting crossing between prev and now.
				var fracDown = (prev.el - minElDeg) / (prev.el - el);
				var los = prev.t + fracDown * stepMs;
				var losAz = interpAz(deg2rad(prev.az), deg2rad(az), fracDown) * 180 / Math.PI;
				var refined = refineTca(open.tca, open.elPrev, open.maxEl, open.elNext, stepMs);
				passes.push({
					aos: open.aos,
					tca: refined.timeMs,
					maxEl: refined.maxEl,
					los: los,
					aosAz: open.aosAz,
					losAz: losAz,
					maxElAz: open.maxElAz,
					inProgress: open.inProgress,
					openEnded: false,
				});
				open = null;
			}

			prev = { t: t, el: el, az: az };
		}

		if (open) {
			var refinedOpen = refineTca(open.tca, open.elPrev, open.maxEl, open.elNext, stepMs);
			passes.push({
				aos: open.aos,
				tca: refinedOpen.timeMs,
				maxEl: refinedOpen.maxEl,
				los: null,
				aosAz: open.aosAz,
				losAz: null,
				maxElAz: open.maxElAz,
				inProgress: open.inProgress,
				openEnded: true,
			});
		}

		return passes;
	}

	// --- Formatting (browser rendering only) ---

	var COMPASS = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];

	function compass(deg) {
		return COMPASS[Math.round(((deg % 360) + 360) % 360 / 22.5) % 16];
	}

	function fmtLocal(ms) {
		return new Intl.DateTimeFormat(undefined, {
			weekday: 'short', day: 'numeric', month: 'short',
			hour: '2-digit', minute: '2-digit', hour12: false,
		}).format(new Date(ms));
	}

	function fmtUtc(ms) {
		return new Intl.DateTimeFormat(undefined, {
			weekday: 'short', day: 'numeric', month: 'short',
			hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'UTC',
		}).format(new Date(ms));
	}

	function fmtDuration(ms) {
		var s = Math.round(ms / 1000);
		var m = Math.floor(s / 60);
		var sec = s % 60;
		return m + 'm ' + (sec < 10 ? '0' : '') + sec + 's';
	}

	function esc(text) {
		var div = document.createElement('div');
		div.textContent = String(text == null ? '' : text);
		return div.innerHTML;
	}

	function render() {
		var box = document.getElementById('satpasses');
		if (!box) {
			return;
		}
		var data = root.SatPassesData || null;
		if (!data) {
			box.innerHTML = '<p>Pass data is missing.</p>';
			return;
		}
		if (!satellite) {
			box.innerHTML = '<p>' + esc(data.i18n.no_lib) + '</p>';
			return;
		}
		if (!data.sats || data.sats.length === 0) {
			box.innerHTML = '<p>' + esc(data.i18n.no_tle) + '</p>';
			return;
		}

		var observerGd = {
			latitude: satellite.degreesToRadians(data.lat),
			longitude: satellite.degreesToRadians(data.lon),
			height: data.height_m / 1000,
		};
		var nowMs = Date.now();
		var endMs = nowMs + data.days * 24 * 3600 * 1000;

		var sections = [];
		var nextPass = null;

		data.sats.forEach(function (sat) {
			var satrec;
			try {
				satrec = satellite.twoline2satrec(sat.tle1, sat.tle2);
			} catch (e) {
				return;
			}
			var passes = computePasses(satrec, observerGd, nowMs, endMs, data.min_elev, STEP_SECONDS);

			passes.forEach(function (p) {
				if (!nextPass || p.aos < nextPass.aos) {
					nextPass = { aos: p.aos, sat: sat, pass: p };
				}
			});

			var rows = passes.map(function (p) {
				var dir = p.losAz === null
					? compass(p.aosAz) + ' → …'
					: compass(p.aosAz) + ' → ' + compass(p.losAz);
				return '<tr' + (p.inProgress ? ' class="satpasses-now"' : '') + '>' +
					'<td>' + esc(fmtLocal(p.aos)) + (p.inProgress ? ' <span class="satpasses-badge">' + esc(data.i18n.in_progress) + '</span>' : '') + '</td>' +
					'<td>' + esc(fmtUtc(p.aos)) + '</td>' +
					'<td>' + esc(fmtLocal(p.tca)) + ' · ' + esc(Math.round(p.maxEl)) + '°</td>' +
					'<td>' + (p.los === null ? '—' : esc(fmtLocal(p.los))) + '</td>' +
					'<td>' + (p.los === null ? '—' : esc(fmtDuration(p.los - p.aos))) + '</td>' +
					'<td>' + esc(dir) + '</td>' +
					'</tr>';
			}).join('');

			var body = rows.length > 0
				? '<div class="satpasses-table-wrap"><table class="satpasses-table"><thead><tr>' +
					'<th>' + esc(data.i18n.aos) + ' (' + esc(data.i18n.local_time) + ')</th>' +
					'<th>' + esc(data.i18n.aos) + ' (' + esc(data.i18n.utc_time) + ')</th>' +
					'<th>' + esc(data.i18n.tca) + ' · ' + esc(data.i18n.max_el) + '</th>' +
					'<th>' + esc(data.i18n.los) + '</th>' +
					'<th>' + esc(data.i18n.duration) + '</th>' +
					'<th>' + esc(data.i18n.direction) + '</th>' +
					'</tr></thead><tbody>' + rows + '</tbody></table></div>'
				: '<p>' + esc(data.i18n.no_passes.replace('%d', data.min_elev).replace('%d', data.days)) + '</p>';

			sections.push(
				'<section class="satpasses-sat"><h3>' + esc(sat.name) + ' <span class="satpasses-mode">' + esc(sat.mode) + '</span></h3>' +
				'<p class="satpasses-freqs">' + esc(data.i18n.up) + ' ' + esc(sat.up) + ' MHz · ' + esc(data.i18n.down) + ' ' + esc(sat.down) + ' MHz' +
				(sat.notes ? '<br><span class="satpasses-notes">' + esc(sat.notes) + '</span>' : '') + '</p>' +
				body + '</section>'
			);
		});

		var html = '';
		if (nextPass) {
			html += '<p class="satpasses-next"><strong>' + esc(data.i18n.next_pass) + ':</strong> ' +
				esc(nextPass.sat.name) + ' — ' + esc(fmtLocal(nextPass.pass.aos)) +
				' (' + esc(fmtUtc(nextPass.pass.aos)) + ' UTC), ' +
				esc(data.i18n.max_el) + ' ' + esc(Math.round(nextPass.pass.maxEl)) + '°</p>';
		}
		html += sections.join('');

		if (data.tle_fetched) {
			var fetched = new Date(data.tle_fetched * 1000);
			var line = data.tle_stale ? data.i18n.tle_stale : data.i18n.tle_line;
			html += '<p class="satpasses-tle">' + esc(line.replace('%s', fetched.toLocaleString())) + '</p>';
		}

		box.innerHTML = html;
	}

	var SatPasses = {
		computePasses: computePasses,
		compass: compass,
		render: render,
	};

	root.SatPasses = SatPasses;

	if (typeof document !== 'undefined') {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', render);
		} else {
			render();
		}
	}
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = SatPasses;
	}
})(typeof window !== 'undefined' ? window : globalThis);
