(function () {
  'use strict';
  // Close the "More" menu when it launches the settings dialog, so the dialog
  // is not sitting behind an open menu.
  Array.prototype.forEach.call(document.querySelectorAll('.menu [data-open-dialog]'), function (item) {
    item.addEventListener('click', function () {
      var menu = item.closest('.menu');
      if (menu) menu.open = false;
    });
  });
})();
