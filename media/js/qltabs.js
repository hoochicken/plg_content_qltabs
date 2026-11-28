/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Switching tabs / opening accordion items is done by Bootstrap (data-bs-toggle).
 * This script only adds deep links:
 *   #<pane-id>              opens that tab / accordion item / button text (ids: "qltabs-1-2" or the tag's id)
 *   #qltab=<id>,<id>        opens several (e.g. an outer and a nested tab)
 *   #<anchor-in-a-pane>     opens the tabs / items around the anchor and scrolls to it
 */

const PANES = '.qltabs .tab-pane, .qltabs .accordion-collapse, .qltabs .qltabs-collapse';

const toggleFor = (pane) => document.querySelector(`.qltabs [data-bs-target="#${CSS.escape(pane.id)}"]`);

const openPane = (pane) => {
  const toggle = toggleFor(pane);
  if (!toggle) {
    return;
  }
  const bs = window.bootstrap || {};

  if (pane.classList.contains('tab-pane')) {
    if (bs.Tab) {
      bs.Tab.getOrCreateInstance(toggle).show();
    } else {
      toggle.click();
    }
    return;
  }

  if (pane.classList.contains('show')) {
    return;
  }
  if (bs.Collapse) {
    // toggle:false – otherwise creating the instance toggles it already
    bs.Collapse.getOrCreateInstance(pane, { toggle: false }).show();
  } else {
    toggle.click();
  }
};

/** opens all panes around the element, outermost first */
const reveal = (element) => {
  const panes = [];
  let pane = element.closest(PANES);
  while (pane) {
    panes.unshift(pane);
    pane = pane.parentElement ? pane.parentElement.closest(PANES) : null;
  }
  panes.forEach(openPane);
  return panes.length > 0;
};

const ids = () => {
  let hash = window.location.hash.slice(1);
  try {
    hash = decodeURIComponent(hash);
  } catch (e) {
    // keep the raw hash
  }
  if (!hash) {
    return [];
  }
  if (hash.startsWith('qltab=')) {
    return hash.slice(6).split(',').map((id) => id.trim()).filter(Boolean);
  }
  return [hash];
};

const fromHash = () => {
  let last = null;
  ids().forEach((id) => {
    const element = document.getElementById(id);
    if (element && reveal(element)) {
      last = element;
    }
  });
  if (!last) {
    return;
  }
  // the browser could not scroll to a hidden element: scroll after the transition
  const target = last.matches(PANES) ? (toggleFor(last) || last) : last;
  window.setTimeout(() => target.scrollIntoView({ block: 'start' }), 400);
};

// modules run at readyState "interactive", possibly before a deferred bootstrap.bundle.js:
// DOMContentLoaded comes after all deferred scripts and modules
if (document.readyState !== 'complete') {
  document.addEventListener('DOMContentLoaded', fromHash);
} else {
  fromHash();
}
window.addEventListener('hashchange', fromHash);
