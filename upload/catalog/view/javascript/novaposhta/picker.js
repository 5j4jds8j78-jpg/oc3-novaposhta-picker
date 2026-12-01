/*
 * Nova Poshta warehouse picker for the OpenCart 3 default checkout.
 * The markup is injected into the "shipping method" step, which OpenCart loads via AJAX,
 * so this file may be executed several times: every run re-binds the current #np-picker only.
 */
(function ($) {
	'use strict';

	var root = document.getElementById('np-picker');

	if (!root || root.getAttribute('data-ready')) {
		return;
	}

	root.setAttribute('data-ready', '1');

	var $root = $(root);
	var $city = $root.find('#np-city');
	var $list = $root.find('#np-city-list');
	var $filter = $root.find('#np-warehouse-filter');
	var $wh = $root.find('#np-warehouse');
	var $status = $root.find('#np-status');
	var $hint = $root.find('#np-hint');
	var d = root.dataset;

	var cityRef = d.cityRef || '';
	var cityName = $city.val();
	var warehouses = [];
	var complete = true;
	var timer = null;
	var whTimer = null;
	var xhrWh = null;
	var xhrCities = null;
	var active = -1;

	function status(text, isError) {
		$status.text(text || '').toggleClass('is-error', !!isError);
	}

	function fmt(tpl) {
		var args = Array.prototype.slice.call(arguments, 1);

		return String(tpl).replace(/%s/g, function () {
			return args.length ? args.shift() : '';
		});
	}

	function escapeHtml(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
		});
	}

	// Show the picker only while the Nova Poshta radio is selected
	function syncVisibility() {
		var $checked = $('input[name="shipping_method"]:checked');
		var on = $checked.length ? String($checked.val()).indexOf('novaposhta.') === 0 : false;

		$root.toggleClass('is-hidden', !on);
	}

	$(document).off('change.np').on('change.np', 'input[name="shipping_method"]', syncVisibility);
	syncVisibility();

	/* ---------- city autocomplete ---------- */

	function closeList() {
		$list.attr('hidden', true).empty();
		$city.attr('aria-expanded', 'false');
		active = -1;
	}

	function renderCities(cities) {
		$list.empty();

		if (!cities.length) {
			$list.append('<li class="np-picker__empty">' + escapeHtml(d.textNotFound) + '</li>');
		}

		$.each(cities, function (i, c) {
			$('<li role="option" class="np-picker__item"></li>')
				.attr('data-ref', c.ref)
				.attr('data-name', c.name)
				.html('<b>' + escapeHtml(c.name) + '</b><span>' + escapeHtml(c.area ? fmt(d.textArea, c.area) : '') + '</span>')
				.appendTo($list);
		});

		$list.removeAttr('hidden');
		$city.attr('aria-expanded', 'true');
	}

	function searchCities(q) {
		if (xhrCities) {
			xhrCities.abort();
		}

		status(d.textLoading);

		xhrCities = $.getJSON(d.urlCities, {q: q})
			.done(function (json) {
				status(json.error || '', !!json.error);
				renderCities(json.cities || []);
			})
			.fail(function (xhr, s) {
				if (s !== 'abort') {
					status(d.textError, true);
				}
			});
	}

	function pickCity($item) {
		cityRef = $item.attr('data-ref');
		cityName = $item.attr('data-name');
		$city.val(cityName);
		closeList();
		loadWarehouses('');
	}

	$city.on('input', function () {
		var q = $.trim($city.val());

		clearTimeout(timer);

		if (q.length < 2) {
			closeList();

			return;
		}

		timer = setTimeout(function () {
			searchCities(q);
		}, 300);
	});

	$city.on('keydown', function (e) {
		var $items = $list.find('.np-picker__item');

		if (!$items.length) {
			return;
		}

		if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
			e.preventDefault();
			active = (active + (e.key === 'ArrowDown' ? 1 : -1) + $items.length) % $items.length;
			$items.removeClass('is-active').eq(active).addClass('is-active');
		} else if (e.key === 'Enter') {
			e.preventDefault();
			pickCity($items.eq(active < 0 ? 0 : active));
		} else if (e.key === 'Escape') {
			closeList();
		}
	});

	$list.on('mousedown', '.np-picker__item', function (e) {
		e.preventDefault();
		pickCity($(this));
	});

	$city.on('blur', function () {
		setTimeout(closeList, 150);
	});

	/* ---------- warehouses ---------- */

	function renderWarehouses(filter) {
		// for incomplete (big city) lists the server already filtered by the query
		var f = complete ? $.trim(filter || '').toLowerCase() : '';
		var selected = $wh.val() || d.warehouseRef;
		var html = '';
		var shown = 0;

		$.each(warehouses, function (i, w) {
			if (f && w.name.toLowerCase().indexOf(f) === -1) {
				return;
			}

			shown++;
			html += '<option value="' + escapeHtml(w.ref) + '"' + (w.ref === selected ? ' selected' : '') + '>' + escapeHtml(w.name) + '</option>';
		});

		$wh.html('<option value="">' + escapeHtml(shown ? fmt(d.textCount, shown) : d.textNotFound) + '</option>' + html);
	}

	function showHint(json) {
		if (complete) {
			$hint.attr('hidden', true).text('');
		} else {
			$hint.removeAttr('hidden').text(fmt(d.textPartial, warehouses.length, json.total || ''));
		}
	}

	// q = '' loads the city list; for big cities (complete = false) q is sent to the server search
	function loadWarehouses(preselect, q) {
		if (xhrWh) {
			xhrWh.abort();
		}

		if (!q) {
			$wh.prop('disabled', true).html('<option value="">' + escapeHtml(d.textLoading) + '</option>');
			$filter.prop('disabled', true).prop('hidden', true).val('');
		}

		status('');

		xhrWh = $.getJSON(d.urlWarehouses, {city_ref: cityRef, q: q || ''})
			.done(function (json) {
				if (json.error) {
					status(json.error, true);

					return;
				}

				warehouses = json.warehouses || [];

				if (!q) {
					complete = json.complete !== false;
					d.warehouseRef = preselect || '';
				}

				renderWarehouses(complete ? $filter.val() : '');
				showHint(json);
				$wh.prop('disabled', !warehouses.length);
				// the text filter: client-side for normal cities, server search for big ones
				$filter.prop('disabled', false).prop('hidden', complete && warehouses.length < 8 && !q);

				if (!warehouses.length) {
					status(d.textNotFound, true);
				}
			})
			.fail(function (xhr, s) {
				if (s !== 'abort') {
					status(d.textError, true);
				}
			});
	}

	$filter.on('input', function () {
		var q = $.trim($filter.val());

		if (complete) {
			renderWarehouses(q);

			return;
		}

		clearTimeout(whTimer);

		whTimer = setTimeout(function () {
			loadWarehouses('', q);
		}, 400);
	});

	$wh.on('change', function () {
		var ref = $wh.val();

		if (!ref) {
			return;
		}

		status(d.textLoading);

		$.post(d.urlSelect, {city_ref: cityRef, warehouse_ref: ref}, null, 'json')
			.done(function (json) {
				if (json.error) {
					status(json.error, true);
				} else {
					d.warehouseRef = ref;
					$('#collapse-shipping-method .alert-danger, #collapse-shipping-method .alert-warning').remove();
					status(d.textSaved.replace('%s', json.cost_text || ''));
					$root.addClass('is-done');
				}
			})
			.fail(function () {
				status(d.textError, true);
			});
	});

	if (cityRef) {
		loadWarehouses(d.warehouseRef);
	}
})(jQuery);
