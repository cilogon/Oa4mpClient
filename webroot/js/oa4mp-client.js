/**
 * COmanage Registry Oa4mpClient Plugin page scripts
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry-plugins
 * @since         Oa4mpClient v8.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

// Copy buttons: a button with data-oa4mp-copy="<input id>" copies that
// input's value to the clipboard and says so on the button for a moment.
// Served from the plugin, so Registry's Content-Security-Policy allows it
// without an inline script.
(function () {
  'use strict';

  function copied(button) {
    var label = button.textContent;
    button.textContent = button.getAttribute('data-oa4mp-copied') || label;
    window.setTimeout(function () {
      button.textContent = label;
    }, 2000);
  }

  function copy(button) {
    var input = document.getElementById(button.getAttribute('data-oa4mp-copy'));

    if (!input) {
      return;
    }

    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(input.value).then(function () {
        copied(button);
      });
      return;
    }

    input.select();
    if (document.execCommand('copy')) {
      copied(button);
    }
  }

  function init() {
    var buttons = document.querySelectorAll('button[data-oa4mp-copy]');

    for (var i = 0; i < buttons.length; i++) {
      buttons[i].addEventListener('click', function (event) {
        copy(event.currentTarget);
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
