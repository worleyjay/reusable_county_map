(function (Drupal, drupalSettings, once) {
  'use strict';

  function countySlug(countyName) {
    return countyName.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  }

  function countyAnchor(countyName, suffix) {
    return countyName.replace(/[^A-Za-z0-9]/g, '') + (suffix || '');
  }

  function buildUrl(countyName, settings, countyConfig) {
    const slug = countyConfig && countyConfig.slug ? countyConfig.slug : countySlug(countyName);
    const anchor = countyConfig && countyConfig.anchor ? countyConfig.anchor : countyAnchor(countyName, settings.anchorSuffix);

    if (settings.linkMode === 'anchor') {
      return (settings.anchorBasePath || '') + '#' + anchor;
    }

    if (settings.linkMode === 'wildcard') {
      return (settings.wildcardUrl || '')
        .replaceAll('{county}', encodeURIComponent(countyName))
        .replaceAll('{county_slug}', encodeURIComponent(slug))
        .replaceAll('{county_anchor}', encodeURIComponent(anchor));
    }

    if (settings.linkMode === 'term_link' && countyConfig && countyConfig.termLink) {
      return countyConfig.termLink;
    }

    return '';
  }

  function showDetails(container, countyName, countyConfig) {
    const details = container.querySelector('[data-county-map-details]');
    if (!details) {
      return;
    }

    const text = countyConfig && countyConfig.text ? countyConfig.text : '';
    details.innerHTML = text ? '<h3>' + Drupal.checkPlain(countyName) + '</h3><div>' + text + '</div>' : '<h3>' + Drupal.checkPlain(countyName) + '</h3>';
  }

  function selectCounty(container, countyName, settings) {
    const countyConfig = settings.counties[countyName] || null;
    showDetails(container, countyName, countyConfig);

    if (settings.linkMode === 'api' && settings.apiUrl) {
      const apiUrl = settings.apiUrl
        .replaceAll('{county}', encodeURIComponent(countyName))
        .replaceAll('{county_slug}', encodeURIComponent(countySlug(countyName)));

      fetch(apiUrl, { credentials: 'same-origin' })
        .then((response) => response.json())
        .then((data) => {
          const details = container.querySelector('[data-county-map-details]');
          if (!details) {
            return;
          }
          const title = data.title || countyName;
          const body = data.text || data.description || data.body || '';
          details.innerHTML = '<h3>' + Drupal.checkPlain(title) + '</h3><div>' + body + '</div>';
        })
        .catch(() => showDetails(container, countyName, countyConfig));
      return;
    }

    const url = buildUrl(countyName, settings, countyConfig);
    if (url && settings.linkMode !== 'none') {
      if (settings.openLinksNewWindow) {
        window.open(url, '_blank', 'noopener');
      }
      else {
        window.location.assign(url);
      }
    }
  }

  Drupal.behaviors.reusableCountyMap = {
    attach(context) {
      once('reusable-county-map', '.reusable-county-map', context).forEach((container) => {
        const settings = drupalSettings.reusableCountyMap && drupalSettings.reusableCountyMap[container.id];
        if (!settings || typeof d3 === 'undefined') {
          return;
        }

        const canvas = container.querySelector('[data-county-map-canvas]');
        const select = container.querySelector('[data-county-map-select]');
        const tooltip = d3.select(canvas).append('div').attr('class', 'reusable-county-map__tooltip');

        const render = function (geoJson) {
          canvas.querySelectorAll('svg').forEach((item) => item.remove());

          const width = Math.max(canvas.clientWidth - 20, 320);
          const height = width * 0.65;
          const projection = d3.geoAlbers()
            .translate([width / 2.6, height / 2.3])
            .rotate([93, 0])
            .scale(width * 7);
          const path = d3.geoPath().projection(projection);

          const svg = d3.select(canvas).append('svg')
            .attr('width', width)
            .attr('height', height)
            .attr('role', 'img')
            .attr('aria-label', 'Missouri county map');

          svg.selectAll('path')
            .data(geoJson.features)
            .enter()
            .append('path')
            .attr('class', 'reusable-county-map__county')
            .attr('tabindex', 0)
            .attr('role', 'button')
            .attr('aria-label', (d) => d.properties.countyname + ' County')
            .attr('d', path)
            .style('fill', (d) => {
              const countyName = d.properties.countyname;
              return settings.counties[countyName] && settings.counties[countyName].color ? settings.counties[countyName].color : settings.defaultColor;
            })
            .on('mouseover focus', function (event, d) {
              const countyName = d.properties.countyname;
              tooltip.text(countyName)
                .style('left', (event.offsetX + 10) + 'px')
                .style('top', Math.max(event.offsetY - 45, 0) + 'px')
                .style('opacity', 1);
            })
            .on('mouseout blur', function () {
              tooltip.style('opacity', 0);
            })
            .on('click', function (event, d) {
              selectCounty(container, d.properties.countyname, settings);
            })
            .on('keydown', function (event, d) {
              if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                selectCounty(container, d.properties.countyname, settings);
              }
            });
        };

        fetch(settings.geoJsonUrl, { credentials: 'same-origin' })
          .then((response) => response.json())
          .then((geoJson) => {
            render(geoJson);
            let resizeTimer;
            window.addEventListener('resize', () => {
              clearTimeout(resizeTimer);
              resizeTimer = setTimeout(() => render(geoJson), 150);
            });
          });

        if (select) {
          select.addEventListener('change', function () {
            if (this.value) {
              selectCounty(container, this.value, settings);
            }
          });
        }
      });
    }
  };
})(Drupal, drupalSettings, once);
