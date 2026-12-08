(function () {
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var finePointer = window.matchMedia('(pointer: fine)').matches;
  var revealSelector = '.card, .panel, table, .payslip, .login-box, main > h1, main > .title-row';
  var tiltSelector = '.card, table:not(.dashboard-table), .login-box';
  var activeTilt = null;
  var activeMagnet = null;

  function addTilt(element) {
    element.classList.add('tilt-target');
    if (!finePointer || reduceMotion) return;

    element.addEventListener('pointerenter', function (event) {
      if (event.pointerType !== 'mouse') return;
      if (activeTilt && activeTilt.element === element) {
        updateTilt(event);
        return;
      }
      if (activeTilt && activeTilt.element !== element) resetTilt(activeTilt.element);
      activeTilt = { element: element, bounds: getStableBounds(element) };
      updateTilt(event);
    });
  }

  function addMagnet(element) {
    element.classList.add('magnetic-btn');
    if (!finePointer || reduceMotion) return;

    element.addEventListener('pointerenter', function (event) {
      if (event.pointerType !== 'mouse') return;
      if (activeMagnet && activeMagnet.element === element) {
        updateMagnet(event);
        return;
      }
      if (activeMagnet && activeMagnet.element !== element) resetMagnet(activeMagnet.element);
      activeMagnet = { element: element, bounds: getStableBounds(element) };
      updateMagnet(event);
    });
  }

  function getStableBounds(element) {
    var bounds = element.getBoundingClientRect();
    return {
      left: bounds.left,
      top: bounds.top,
      right: bounds.right,
      bottom: bounds.bottom,
      width: bounds.width,
      height: bounds.height
    };
  }

  function contains(bounds, event) {
    return event.clientX >= bounds.left && event.clientX <= bounds.right &&
      event.clientY >= bounds.top && event.clientY <= bounds.bottom;
  }

  function updateTilt(event) {
    if (!activeTilt) return;
    if (!contains(activeTilt.bounds, event)) {
      resetTilt(activeTilt.element);
      activeTilt = null;
      return;
    }

    var x = (event.clientX - activeTilt.bounds.left) / activeTilt.bounds.width - 0.5;
    var y = (event.clientY - activeTilt.bounds.top) / activeTilt.bounds.height - 0.5;
    activeTilt.element.style.setProperty('--tilt-x', (-y * 2).toFixed(2) + 'deg');
    activeTilt.element.style.setProperty('--tilt-y', (x * 2).toFixed(2) + 'deg');
    activeTilt.element.style.setProperty('--tilt-lift', '-1px');
    activeTilt.element.classList.add('is-tilting');
  }

  function updateMagnet(event) {
    if (!activeMagnet) return;
    if (!contains(activeMagnet.bounds, event)) {
      resetMagnet(activeMagnet.element);
      activeMagnet = null;
      return;
    }

    var x = (event.clientX - activeMagnet.bounds.left - activeMagnet.bounds.width / 2) * 0.12;
    var y = (event.clientY - activeMagnet.bounds.top - activeMagnet.bounds.height / 2) * 0.12;
    activeMagnet.element.style.setProperty('--mag-x', Math.max(-5, Math.min(5, x)).toFixed(1) + 'px');
    activeMagnet.element.style.setProperty('--mag-y', Math.max(-5, Math.min(5, y)).toFixed(1) + 'px');
    activeMagnet.element.classList.add('is-magnetic');
  }

  function resetTilt(element) {
    element.style.setProperty('--tilt-x', '0deg');
    element.style.setProperty('--tilt-y', '0deg');
    element.style.setProperty('--tilt-lift', '0px');
    element.classList.remove('is-tilting');
  }

  function resetMagnet(element) {
    element.style.setProperty('--mag-x', '0px');
    element.style.setProperty('--mag-y', '0px');
    element.classList.remove('is-magnetic');
  }

  function resetInteractions() {
    if (activeTilt) resetTilt(activeTilt.element);
    if (activeMagnet) resetMagnet(activeMagnet.element);
    activeTilt = null;
    activeMagnet = null;
  }

  function trackPointer(event) {
    if (event.pointerType !== 'mouse') return;
    updateTilt(event);
    updateMagnet(event);
  }

  function initializeEffects() {
    var targets = document.querySelectorAll(revealSelector);
    var tiltTargets = document.querySelectorAll(tiltSelector);
    var magnets = document.querySelectorAll('.btn');

    targets.forEach(function (element) {
      element.classList.add('reveal-target');
    });
    tiltTargets.forEach(addTilt);
    magnets.forEach(addMagnet);

    if (finePointer && !reduceMotion) {
      window.addEventListener('pointermove', trackPointer, { passive: true });
      window.addEventListener('scroll', resetInteractions, { passive: true });
      window.addEventListener('blur', resetInteractions);
    }

    if (reduceMotion || !('IntersectionObserver' in window)) {
      targets.forEach(function (element) {
        element.classList.add('is-visible');
      });
      return;
    }

    document.documentElement.classList.add('effects-ready');
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        observer.unobserve(entry.target);
      });
    }, { threshold: 0.08 });

    targets.forEach(function (element) {
      observer.observe(element);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeEffects);
  } else {
    initializeEffects();
  }
})();
