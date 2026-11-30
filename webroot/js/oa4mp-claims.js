/**
 * COmanage Registry Oa4mpClient Plugin Claim form script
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

// The Claim form (templates/Oa4mpClaims/claim_form.php), ported from the
// script of View/Oa4mpClientClaims/fields.inc in release 7.0.0. It shows the
// inputs that apply to the chosen source and fills in or fixes the settings
// the 7.0.0 form did. It never disables an input, so Registry's form
// protection sees every field it drew; the controller checks every value
// again. Served from the plugin, so Registry's Content-Security-Policy
// allows it without an inline script; its settings come from the JSON
// block the template writes.
(function () {
  'use strict';

  var config;
  var form;

  function byId(id) {
    return document.getElementById(id);
  }

  function show(id, visible) {
    var element = byId(id);

    if (element) {
      element.hidden = !visible;
    }
  }

  function behaviour(source) {
    return (config.behaviour && config.behaviour[source]) || {};
  }

  function source() {
    return byId('source-model').value;
  }

  function setIfEmpty(id, value) {
    var input = byId(id);

    if (input && value !== undefined && value !== null && input.value === '') {
      input.value = value;
    }
  }

  function constraint(src, field) {
    return byId('constraint-' + src.toLowerCase() + '-' + field);
  }

  // Rebuild the value field choices for a source, keeping the chosen one
  // when the source still offers it. A source with one field has it chosen
  // and the choice hidden.
  function fillValueFields(src) {
    var select = byId('source-model-claim-value-field');
    var fields = (config.valueFields && config.valueFields[src]) || {};
    var keys = Object.keys(fields);
    var chosen = select.value;

    while (select.options.length > 0) {
      select.remove(0);
    }

    select.add(new Option('', ''));

    keys.forEach(function (key) {
      select.add(new Option(fields[key], key));
    });

    if (keys.indexOf(chosen) !== -1) {
      select.value = chosen;
    } else if (keys.length === 1) {
      select.value = keys[0];
    } else {
      select.value = behaviour(src).defaults && behaviour(src).defaults.valueField
        ? behaviour(src).defaults.valueField
        : '';
    }

    show('oa4mp-claim-value-field', keys.length > 1);
  }

  function delimitedOption(enabled) {
    var select = byId('claim-multiple-value-serialization');

    for (var i = 0; i < select.options.length; i++) {
      if (select.options[i].value === 'delimited_string') {
        select.options[i].disabled = !enabled;
      }
    }

    if (!enabled && select.value === 'delimited_string') {
      select.value = 'json_array';
    }
  }

  // Show the settings that apply: the multiple value format only when every
  // value is sent (or the source always sends several), and the delimiter
  // only for a delimited string. A setting that is hidden is cleared, as the
  // 7.0.0 form cleared it.
  function refresh() {
    var src = source();
    var b = behaviour(src);
    var selection = byId('claim-value-selection');
    var serialization = byId('claim-multiple-value-serialization');
    var delimiter = byId('claim-value-string-serialization-delimiter');
    var valueField = byId('source-model-claim-value-field').value;
    var fixedArray = false;
    var showSelection = src !== '' && !b.fixedSelection;
    var showSerialization;

    if (b.fixedSelection) {
      selection.value = b.fixedSelection;
    }

    if (b.ownerFixesArray) {
      var owner = constraint(src, 'owner');
      fixedArray = owner !== null && owner.checked;
    }

    if (b.allFieldsFixArray && valueField === 'all') {
      fixedArray = true;
    }

    if (b.primaryFixesFirst) {
      var primary = constraint(src, 'primary');

      if (primary !== null && primary.checked) {
        selection.value = 'first';
        showSelection = false;
      }
    }

    if (b.fixedSerialization) {
      serialization.value = b.fixedSerialization;
      fixedArray = true;
    }

    delimitedOption(!fixedArray);

    showSerialization = src !== '' && showSelection !== false
      && (b.serializationAlways || selection.value === 'all');

    if (b.serializationAlways || b.fixedSerialization) {
      showSerialization = true;
    }

    if (!showSerialization) {
      serialization.value = '';
    } else if (serialization.value === '') {
      serialization.value = 'json_array';
    }

    if (serialization.value === 'delimited_string') {
      if (delimiter.value === '') {
        delimiter.value = ',';
      }
    } else {
      delimiter.value = '';
    }

    show('oa4mp-claim-value-selection', showSelection);
    show('oa4mp-claim-serialization', showSerialization && !b.fixedSerialization);
    show('oa4mp-claim-delimiter', serialization.value === 'delimited_string');
    show('oa4mp-claim-json-format', src !== '' && b.jsonFormat === true);
  }

  // Show the chosen source's inputs and fill in its defaults.
  function applySource(initial) {
    var src = source();
    var b = behaviour(src);
    var defaults = b.defaults || {};
    var items = document.querySelectorAll('li.oa4mp-claim-constraint');

    for (var i = 0; i < items.length; i++) {
      items[i].hidden = items[i].getAttribute('data-oa4mp-source') !== src;
    }

    fillValueFields(src);

    if (!initial) {
      byId('claim-value-selection').value = '';
      byId('claim-multiple-value-serialization').value = '';
    }

    setIfEmpty('claim-value-json-format', defaults.json);
    // As on the 7.0.0 form, a Claim takes the first value found unless told
    // otherwise.
    setIfEmpty('claim-value-selection', src === '' ? null : defaults.selection || 'first');
    setIfEmpty('claim-multiple-value-serialization', defaults.serialization);

    if (b.jsonFormat !== true && src !== '') {
      byId('claim-value-json-format').value = defaults.json || 'string';
    }

    refresh();
  }

  function message(id, text, visible) {
    var element = byId(id);

    element.textContent = visible ? text : '';
    element.hidden = !visible;
  }

  // The name a configured claim may not have, compared exactly, case and
  // surrounding spaces included, as the save's refusal and the DynamoDB
  // claims script compare it. Save stays disabled while it is typed.
  function checkName() {
    var value = byId('claim-name').value;
    var normalized = value.trim().toLowerCase();
    var reserved = config.reservedName !== null && config.reservedName !== '' && value === config.reservedName;

    message('oa4mp-claim-name-override', config.overrideMessage,
      normalized !== '' && (config.standardClaims || []).indexOf(normalized) !== -1);
    message('oa4mp-claim-name-reserved', config.reservedMessage, reserved);
    byId('oa4mp-claim-save').disabled = reserved;
  }

  function init() {
    var block = byId('oa4mp-claims-config');
    form = byId('oa4mp-claim-form');

    if (!block || !form) {
      return;
    }

    config = JSON.parse(block.textContent);

    byId('source-model').addEventListener('change', function () {
      applySource(false);
    });
    byId('source-model-claim-value-field').addEventListener('change', refresh);
    byId('claim-value-selection').addEventListener('change', refresh);
    byId('claim-multiple-value-serialization').addEventListener('change', refresh);
    byId('claim-name').addEventListener('input', checkName);

    var boxes = document.querySelectorAll('li.oa4mp-claim-constraint input[type="checkbox"]');

    for (var i = 0; i < boxes.length; i++) {
      boxes[i].addEventListener('change', refresh);
    }

    applySource(true);
    checkName();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
