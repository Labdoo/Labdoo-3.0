(function ($, Drupal, once) {
  const world = [[-90, -180], [90, 180]];

  function worldZoom(container) {
    // At zoom zero Web Mercator fits the whole world into a 256px square.
    // Allow one pixel per edge for Leaflet's rounded tile origins.
    const size = Math.max(container.clientWidth, container.clientHeight) + 2;
    // Use binary fractions so zooming in and out returns exactly to the limit.
    return Math.max(0, Math.ceil(Math.log2(size / 256) * 256) / 256);
  }

  function createMap(container, zoom) {
    const minimum = worldZoom(container);
    const map = L.map(container, {
      minZoom: minimum,
      zoomSnap: 0,
      maxBounds: world,
    }).setView([20, 0], zoom ?? minimum);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      noWrap: true,
      bounds: world,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);
    return map;
  }

  Drupal.behaviors.labdooMap = {
    attach: function (context, settings) {
      const target = context.matches?.('.labdoo-map-container') ? [context] : '.labdoo-map-container';
      const elements = once('labdoo-map', target, context);

      elements.forEach(function (el) {
        var $container = $(el);
        var type = $container.data('labdoo-map-type');
        var nid = $container.data('nid');

        if (typeof L === 'undefined') {
          console.error('Leaflet is not loaded.');
          return;
        }

        function initializeMap() {
          var nativeWrapper = el.querySelector('.geolocation-map-wrapper');
          if (nid && nativeWrapper && document.body.classList.contains('labdoo-next') && Drupal.geolocation && Drupal.geolocation.maps) {
            // Wait for the provider's real map, including deferred imports.
            // A timer can otherwise create a second map before it is ready.
            Drupal.geolocation.maps.getMap(nativeWrapper.id).then(function (provider) {
              if (!el.isConnected || !provider.leafletMap) return;
              var nativeMap = provider.leafletMap;
              el._leaflet_map = nativeMap;
              enableInteractions(nativeMap);
              loadAndDrawTrajectory(nativeMap, nid);
            });
            return;
          }
          // If NID is present, we look for an existing Leaflet map on this element
          // or its children, or we initialize a new one.
          if (nid) {
            // Geolocation module might have already initialized a map.
            // We check multiple times to ensure we catch it.
            var checkCount = 0;
            var maxChecks = 10;
            var checkInterval = setInterval(function() {
              checkCount++;
              var map;

              // Try to find the map in various common locations
              if (el._leaflet_map) {
                map = el._leaflet_map;
              } else if (el.geolocationMap && el.geolocationMap.leafletMap) {
                map = el.geolocationMap.leafletMap;
              } else {
                // Geolocation might store it in data
                var geoData = $(el).data('geolocation-map');
                if (geoData && geoData.leafletMap) {
                  map = geoData.leafletMap;
                } else {
                  $container.find('*').each(function() {
                    if (this._leaflet_map) {
                      map = this._leaflet_map;
                      return false;
                    }
                    if (this.geolocationMap && this.geolocationMap.leafletMap) {
                      map = this.geolocationMap.leafletMap;
                      return false;
                    }
                    var childGeoData = $(this).data('geolocation-map');
                    if (childGeoData && childGeoData.leafletMap) {
                      map = childGeoData.leafletMap;
                      return false;
                    }
                  });
                }
              }

              if (!map && checkCount === 1) {
                if (!$container.hasClass('leaflet-container')) {
                  map = createMap(el, 2);
                }
              }

              if (map) {

                // Ensure we have a reference on the element for future behaviors
                if (!el._leaflet_map) el._leaflet_map = map;

                // We need to re-enable interactions even if we already did,
                // just in case another script disabled them in between.
                // But we only want to do the heavy setup (like wheel listeners) once.
                forceInteractions(map);

                if (!map._labdooInteractionsEnabled) {
                  enableInteractions(map);
                }

                if (checkCount === 1) {
                  loadAndDrawTrajectory(map, nid);
                }

                // We keep checking a few times even if found, because Geolocation might
                // re-initialize or override settings shortly after creation.
                if (checkCount >= maxChecks) {
                  clearInterval(checkInterval);
                }
              } else if (checkCount >= maxChecks) {
                clearInterval(checkInterval);
              }
            }, 1000);
          }
          else {
            var clustered = document.body.classList.contains('labdoo-next');
            var school = type === 'edoovillage';
            var map = createMap(el, clustered ? undefined : 2);
            enableInteractions(map);

            var supportsClusters = false;
            var firstResponse = true;
            var revision = 0;
            var pending;
            var refreshTimer;
            var markers;
            var serverClusters = L.layerGroup().addTo(map);
            var apiUrl = new URL(Drupal.url('api/map-points/' + type), window.location.origin);
            apiUrl.search = window.location.search;

            function ready(current) {
              if (current === revision) el.setAttribute('aria-busy', 'false');
            }
            function addPoints(response) {
              supportsClusters = !Array.isArray(response) && Array.isArray(response.points);
              var data = supportsClusters ? response.points : response;
              if (!Array.isArray(data)) return;
              var current = ++revision;
              if (markers) map.removeLayer(markers);
              serverClusters.clearLayers();
              var localMarkers = L.markerClusterGroup({
                chunkedLoading: true, chunkInterval: 8, chunkDelay: 8,
                chunkProgress: function (processed, total) {
                  if (processed === total) ready(current);
                }
              });
              markers = localMarkers;
              var queue = [];
              var bounds = L.latLngBounds([]);
              var index = 0;
              function createChunk() {
                if (current !== revision || !el.isConnected) return;
                var started = performance.now();
                while (index < data.length && performance.now() - started < 8) {
                  var point = data[index++];
                  if (point.lat === null || point.lat === '' || point.lon === null || point.lon === '' || !Number.isFinite(Number(point.lat)) || !Number.isFinite(Number(point.lon))) continue;
                  var position = [Number(point.lat), Number(point.lon)];
                  bounds.extend(position);
                  if (supportsClusters && Number.isSafeInteger(point.count) && point.count > 1) {
                    (function (location, coordinates) {
                      var icon = L.divIcon({
                        html: '<div><span>' + location.count + '</span></div>',
                        className: 'marker-cluster marker-cluster-small ldn-server-cluster',
                        iconSize: L.point(40, 40)
                      });
                      L.marker(coordinates, {icon: icon, title: String(location.count)})
                        .on('click', function () { map.setView(coordinates, Math.min(18, map.getZoom() + 2)); })
                        .addTo(serverClusters);
                    })(point, position);
                  } else {
                    (function (location, coordinates) {
                      var markerOptions = {alt: location.title || (school ? Drupal.t('Edoovillage') : String(location.id))};
                      var marker = L.marker(coordinates, markerOptions).bindPopup(function () {
                        var link = document.createElement('a');
                        var target = (type === 'labdooer' || type === 'user') ? 'user/' : 'node/';
                        link.href = Drupal.url(target + location.id);
                        link.textContent = location.title;
                        return link;
                      });
                      queue.push(marker);
                    })(point, position);
                  }
                }
                if (index < data.length) {
                  setTimeout(createChunk, 0);
                } else {
                  map.addLayer(localMarkers);
                  // MarkerCluster 1.5.3 rounds down the root level when building
                  // its tree, but uses the exact minimum when drawing singles.
                  localMarkers._topClusterLevel._zoom = map.getMinZoom() - 1;
                  localMarkers.addLayers(queue);
                  if (!queue.length) ready(current);
                  if (firstResponse) {
                    firstResponse = false;
                    var extent = supportsClusters && response.bounds ? L.latLngBounds(response.bounds) : bounds;
                    if (extent.isValid()) {
                      // Leave room for the zoom controls above the westernmost pins.
                      map.fitBounds(extent, {paddingTopLeft: [50, 90], paddingBottomRight: [50, 50], maxZoom: 15});
                    }
                  }
                }
              }
              createChunk();
            }
            function loadPoints() {
              if (pending) pending.abort();
              var url = new URL(apiUrl);
              if (clustered) {
                url.searchParams.set('_map', 'clusters');
                url.searchParams.set('zoom', String(Math.min(18, Math.round(map.getZoom()))));
                if (!firstResponse) {
                  var bounds = map.getBounds();
                  if (bounds.getEast() - bounds.getWest() < 360) {
                    var longitude = function (value) { return ((value + 180) % 360 + 360) % 360 - 180; };
                    url.searchParams.set('bbox', [longitude(bounds.getWest()), Math.max(-90, bounds.getSouth()), longitude(bounds.getEast()), Math.min(90, bounds.getNorth())].map(function (value) { return value.toFixed(4); }).join(','));
                  }
                }
              }
              el.setAttribute('aria-busy', 'true');
              pending = $.getJSON(url.toString(), addPoints).fail(function (xhr, status) {
                if (status !== 'abort') el.setAttribute('aria-busy', 'false');
              });
            }
            map.on('moveend', function () {
              if (!clustered || !supportsClusters) return;
              clearTimeout(refreshTimer);
              refreshTimer = setTimeout(loadPoints, 120);
            });
            loadPoints();
          }

        }
        // Public maps below the fold load as they approach the viewport. The
        // observer also waits for maps that the dashboard toggle has collapsed.
        if (document.body.classList.contains('labdoo-next') && 'IntersectionObserver' in window) {
          var observer = new IntersectionObserver(function (entries) {
            if (entries.some(function (entry) { return entry.isIntersecting; })) {
              observer.disconnect();
              initializeMap();
            }
          }, {rootMargin: '0px'});
          observer.observe(el);
        } else {
          initializeMap();
        }

        function enableInteractions(map) {
          if (map._labdooInteractionsEnabled) return;
          map._labdooInteractionsEnabled = true;

          // Track the container itself when the chart beside the map is toggled.
          const canvas = map.getContainer();
          map.options.zoomSnap = 0;
          map.options.maxBoundsViscosity = 1;
          map.setMaxBounds(world);
          function updateMinimum() {
            if (!canvas.clientWidth || !canvas.clientHeight) return;
            const atMinimum = map.getZoom() === map.getMinZoom();
            const minimum = worldZoom(canvas);
            map.setMinZoom(minimum);
            if (atMinimum && map.getZoom() > minimum) {
              map.setZoom(minimum, {animate: false});
            }
          }
          updateMinimum();
          map.on('resize', updateMinimum);
          if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(() => map.invalidateSize());
            observer.observe(canvas);
            map.on('unload', () => observer.disconnect());
          }

          forceInteractions(map);

          if (map.touchZoom) map.touchZoom.enable();
          if (map.doubleClickZoom) map.doubleClickZoom.enable();
          if (map.scrollWheelZoom) map.scrollWheelZoom.enable();
          if (map.boxZoom) map.boxZoom.enable();
          if (map.keyboard) map.keyboard.enable();
          if (map.tap) map.tap.enable();

          map.options.scrollWheelZoom = true;
          map.options.doubleClickZoom = true;
          map.options.touchZoom = true;
          map.options.boxZoom = true;
          map.options.keyboard = true;

          // Invalidate size once to ensure proper rendering
          setTimeout(function() {
            map.invalidateSize();
          }, 200);

          var container = map.getContainer();
          if (container) {
            container.style.pointerEvents = 'auto';
            $(container).find('.leaflet-map-pane').css('pointer-events', 'auto');
            $(container).find('.leaflet-overlay-pane').css('pointer-events', 'none');
            $(container).find('.leaflet-shadow-pane').css('pointer-events', 'none');
            $(container).find('.leaflet-marker-pane').css('pointer-events', 'auto');
            $(container).find('.leaflet-tile-pane').css('pointer-events', 'auto');
            $(container).find('.leaflet-objects-pane').css('pointer-events', 'none');
            $(container).find('svg.leaflet-zoom-animated').css('pointer-events', 'none');
            $(container).find('path.leaflet-interactive').css('pointer-events', 'none');
            $(container).find('.leaflet-gesture-handling-touch-overlay').css('pointer-events', 'none');
            $(container).find('.leaflet-gesture-handling-scroll-overlay').css('pointer-events', 'none');

            // Force interaction by adding event listeners to the container
            // to re-enable dragging if something disabled it
            $(container).on('mousedown touchstart', function() {
              forceInteractions(map);
            });

            // Add a capture-phase wheel listener so wheel events intercepted by child
            // elements (tile images, SVG panes) still trigger zoom.
            if (!container._labdooScrollZoom) {
              container._labdooScrollZoom = true;
              container.addEventListener('wheel', function(e) {
                // If the user is dragging, let's not interfere with zoom here if possible,
                // but usually wheel and dragging don't happen together.
                // We use setZoomAround to maintain the zoom functionality requested.
                e.preventDefault();
                var delta = e.deltaY > 0 ? -1 : 1;
                var containerPoint = map.mouseEventToContainerPoint(e);
                map.setZoomAround(containerPoint, map.getZoom() + delta);
              }, {capture: true, passive: false});
            }
          }
        }

        function forceInteractions(map) {
          var container = map.getContainer();

          if (map.dragging) {
            map.dragging.enable();
          }
          map.options.dragging = true;

          if (map.gestureHandling) {
            if (map.gestureHandling.enabled()) {
              map.gestureHandling.disable();
            }
          }

          // Geolocation specific override
          if (map.options.gestureHandling) {
            map.options.gestureHandling = false;
          }

          if (container) {
            $(container).find('.leaflet-gesture-handling-touch-overlay').css('pointer-events', 'none');
            $(container).find('.leaflet-gesture-handling-scroll-overlay').css('pointer-events', 'none');
            // Some versions use this class
            $(container).find('.leaflet-gesture-handling-overlay').css('pointer-events', 'none');
            $(container).find('.leaflet-overlay-pane').css('pointer-events', 'none');
            $(container).find('.leaflet-shadow-pane').css('pointer-events', 'none');
            $(container).find('svg.leaflet-zoom-animated').css('pointer-events', 'none');
            $(container).find('path.leaflet-interactive').css('pointer-events', 'none');
          }
        }

        function loadAndDrawTrajectory(map, nid) {
          $.getJSON(Drupal.url('api/node-trajectory/' + nid), function (trajectory) {
            if (trajectory.length > 0) {
              var latlngs = [];
              var trajectoryMarkers = L.featureGroup();

              $.each(trajectory, function (i, point) {
                latlngs.push([point.lat, point.lon]);

                // Add markers for each point in trajectory if it's a detail map
                var icon = L.divIcon({
                  className: 'labdoo-map-numbered-marker',
                  html: '<span>' + (point.index || (i + 1)) + '</span>',
                  iconSize: [26, 26],
                  iconAnchor: [13, 13]
                });

                var popupContent = '<strong>' + Drupal.t('Point') + ' ' + (point.index || (i + 1)) + '</strong>';
                if (point.date) {
                  popupContent += '<br>' + Drupal.t('Date') + ': ' + point.date;
                }

                var marker = L.marker([point.lat, point.lon], {icon: icon})
                  .bindPopup(popupContent);
                trajectoryMarkers.addLayer(marker);
              });

              if (latlngs.length > 1) {
                L.polyline(latlngs, {
                  color: '#00aeee', // Labdoo blue
                  weight: 4,
                  opacity: 0.8,
                  dashArray: '8, 12',
                  interactive: false
                }).addTo(map);
              }

              trajectoryMarkers.addTo(map);
              // Leaflet ignores fitBounds during the provider's initial zoom.
              function fitTrajectory() {
                map.fitBounds(trajectoryMarkers.getBounds(), {padding: [50, 50], maxZoom: 15});
              }
              if (map.getPane('mapPane').classList.contains('leaflet-zoom-anim')) {
                map.once('zoomend', fitTrajectory);
              } else {
                fitTrajectory();
              }
            }
          });
        }
      });
    }
  };

  Drupal.behaviors.labdooProximityOriginMap = {
    attach: function (context) {
      const exposedForms = once('labdoo-proximity-origin-map', '.views-exposed-form', context);

      exposedForms.forEach(function (formEl) {
        var $form = $(formEl);
        var $latInput = $form.find('input[name*="[source_configuration][origin][lat]"]');
        var $lonInput = $form.find('input[name*="[source_configuration][origin][lon]"]');

        if (!$latInput.length || !$lonInput.length || typeof L === 'undefined') {
          return;
        }

        var originContainer = $latInput.closest('.proximity-origin');
        if (!originContainer.length) {
          originContainer = $latInput.closest('.form-item').parent();
        }

        $latInput.prop('readonly', true).attr('aria-readonly', 'true');
        $lonInput.prop('readonly', true).attr('aria-readonly', 'true');
        $form.addClass('labdoo-proximity-origin-compact');

        if (originContainer.length) {
          originContainer.addClass('labdoo-proximity-origin-container');

          // Hide help text using robust selectors (Drupal markup varies by theme/module).
          originContainer.find('.description, .form-item__description, .fieldset__description').addClass('labdoo-proximity-origin-help-hidden');

          // Fallback: hide matching plain text description if classes differ.
          originContainer.find('div, p, span').filter(function () {
            return $(this).text().trim() === 'Value in decimal degrees. Use dot (.) as decimal separator.';
          }).addClass('labdoo-proximity-origin-help-hidden');

          // Mark the lat/lon wrappers regardless of exact wrapper class.
          $latInput.closest('.js-form-item, .form-item').addClass('labdoo-proximity-origin-item');
          $lonInput.closest('.js-form-item, .form-item').addClass('labdoo-proximity-origin-item');

          // Keep the origin title in one line.
          originContainer.find('.fieldset__legend, .fieldset-legend, legend, > label').addClass('labdoo-proximity-origin-nowrap');
        }

        var mapWrapper = document.createElement('div');
        mapWrapper.className = 'labdoo-proximity-origin-map-wrapper';

        var mapCanvas = document.createElement('div');
        mapCanvas.className = 'labdoo-proximity-origin-map';
        mapCanvas.style.height = '260px';
        mapCanvas.style.marginTop = '4px';
        mapCanvas.style.border = '1px solid #d9d9d9';
        mapCanvas.style.borderRadius = '4px';

        mapWrapper.appendChild(mapCanvas);

        if (originContainer.length) {
          originContainer.after(mapWrapper);
        }
        else {
          formEl.appendChild(mapWrapper);
        }

        bindMapToOriginInputs(mapCanvas, $form, $latInput, $lonInput);
      });

      function bindMapToOriginInputs(mapCanvas, $form, $latInput, $lonInput) {
        var defaultCenter = [20, 0];
        var defaultZoom = 2;
        var selectedZoom = 9;
        var map = L.map(mapCanvas).setView(defaultCenter, defaultZoom);
        var syncingInputs = false;

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        var originMarker;

        function toFixedCoord(value) {
          return Number(value).toFixed(6);
        }

        function isValidCoord(lat, lon) {
          return !isNaN(lat) && !isNaN(lon) && lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180;
        }

        function setOrigin(lat, lon, moveMap) {
          if (!isValidCoord(lat, lon)) {
            return;
          }

          var latValue = toFixedCoord(lat);
          var lonValue = toFixedCoord(lon);

          syncingInputs = true;
          $latInput.val(latValue);
          $lonInput.val(lonValue);
          syncingInputs = false;

          var summarySelector = '.proximity-origin-summary .geofield-lat-summary, .proximity-origin-summary .geofield-lon-summary';
          if ($form.find(summarySelector).length) {
            $form.find('.proximity-origin-summary .geofield-lat-summary').text(' ' + latValue);
            $form.find('.proximity-origin-summary .geofield-lon-summary').text(' ' + lonValue);
          }

          if (!originMarker) {
            originMarker = L.marker([lat, lon], {
              draggable: true,
              title: Drupal.t('Punto de origen')
            }).addTo(map);

            originMarker.on('dragend', function (event) {
              var markerPosition = event.target.getLatLng();
              setOrigin(markerPosition.lat, markerPosition.lng, false);
            });
          }
          else {
            originMarker.setLatLng([lat, lon]);
          }

          if (moveMap) {
            map.setView([lat, lon], Math.max(map.getZoom(), selectedZoom));
          }
        }

        function syncFromInputs() {
          if (syncingInputs) {
            return;
          }

          var inputLat = parseFloat($latInput.val());
          var inputLon = parseFloat($lonInput.val());
          if (isValidCoord(inputLat, inputLon)) {
            setOrigin(inputLat, inputLon, true);
          }
        }

        var initialLat = parseFloat($latInput.val());
        var initialLon = parseFloat($lonInput.val());
        if (isValidCoord(initialLat, initialLon)) {
          setOrigin(initialLat, initialLon, true);
        }

        map.on('click', function (event) {
          setOrigin(event.latlng.lat, event.latlng.lng, false);
        });

        $latInput.on('change input', syncFromInputs);
        $lonInput.on('change input', syncFromInputs);

        setTimeout(function () {
          map.invalidateSize();
        }, 100);
      }
    }
  };
})(jQuery, Drupal, once);
