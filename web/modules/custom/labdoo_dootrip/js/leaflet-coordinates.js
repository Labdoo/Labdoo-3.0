/**
 * @file
 * Keep coordinate-only trip widgets independent of Google Maps.
 */

(function (Drupal) {
  'use strict';

  const widget = Drupal.geoFieldMap;
  const loadGoogle = widget.loadGoogle;
  const reverseGeocode = widget.reverse_geocode;

  // Geofield Map 11.1 loads Google even for Leaflet when Drupal's geocoder
  // is unavailable. Leaflet is already a dependency of this library.
  widget.loadGoogle = function (mapid, key, callback) {
    const options = this.map_data[mapid];
    if (!options.labdooCoordinatesOnly) {
      return loadGoogle.call(this, mapid, key, callback);
    }
    callback();
    options.marker.getElement().alt = options.labdooMarkerLabel;
  };

  // A marker move must not read cached addresses into a missing search field.
  widget.reverse_geocode = function (mapid, position) {
    if (!this.map_data[mapid].labdooCoordinatesOnly) {
      return reverseGeocode.call(this, mapid, position);
    }
  };
})(Drupal);
