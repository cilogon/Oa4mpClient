<?php
/**
 * COmanage Registry Oa4mpClient Plugin Claim Form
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

declare(strict_types=1);

// The form of a Claim, drawn in place of Registry's standard form (see
// fields.inc). Ported from View/Oa4mpClientClaims/fields.inc in release
// 7.0.0, for DynamoDB claims only.
//
// Every input is drawn; webroot/js/oa4mp-claims.js shows those that apply
// to the chosen source and fills in the settings the 7.0.0 form filled in.
// Each source has its own constraint inputs, named
// constraints[<source>][<constraint_field>], and the controller reads only
// those of the chosen source and checks every value again, whatever the
// form says. The client's reserved key claim name is warned about here and
// refused by the controller.

use Oa4mpClient\Lib\Oa4mp\ClaimSources;

$claimId = $vv_obj->isNew() ? null : (int)$vv_obj->get('id');
$clientId = (int)$vv_obj->get('oa4mp_oidc_client_id');
$current = (string)$vv_obj->get('source_model');

$formUrl = ['plugin' => 'Oa4mpClient', 'controller' => 'Oa4mpClaims', 'action' => $vv_action];

if ($claimId !== null) {
  $formUrl[] = $claimId;
}

$formUrl['?'] = ['oa4mp_oidc_client_id' => $clientId];

// The sources the editor offers, and a stored source it no longer offers,
// so a stored Claim shows what it is.
$sourceOptions = [];

foreach ($vv_offered_sources as $source) {
  $sourceOptions[$source] = $vv_source_labels[$source];
}

if ($current !== '' && !isset($sourceOptions[$current])) {
  $sourceOptions[$current] = $vv_source_labels[$current] ?? $current;
}

$label = fn(string $key, array $params = []): string => __d('oa4mp_client', $key, $params);

// The fields each source's value may come from, labelled.
$valueFields = [];

foreach (array_keys($sourceOptions) as $source) {
  foreach (ClaimSources::valueFields(source: $source) as $field) {
    $valueFields[$source][$field] = $label('enumeration.ClaimValueField.' . $source . '.' . $field);
  }
}

// How the form behaves for each source, as the 7.0.0 form did: the fields
// it shows, the settings it fixes, and those it fills in when empty.
$behaviour = [
  'EmailAddress' => [
    'defaults' => ['json' => 'string', 'serialization' => 'json_array'],
    'jsonFormat' => false,
  ],
  'CoGroupMember' => [
    'defaults' => ['json' => 'string', 'selection' => 'all', 'serialization' => 'json_array'],
    'jsonFormat' => false,
    'fixedSelection' => 'all',
    'serializationAlways' => true,
    'ownerFixesArray' => true,
  ],
  'Identifier' => [
    'defaults' => [],
    'jsonFormat' => true,
  ],
  'Name' => [
    'defaults' => ['json' => 'string', 'selection' => 'first', 'serialization' => 'json_array', 'valueField' => 'all'],
    'jsonFormat' => false,
    'primaryFixesFirst' => true,
  ],
  'CoPersonRole' => [
    'defaults' => ['json' => 'string', 'valueField' => 'all'],
    'jsonFormat' => false,
    'allFieldsFixArray' => true,
  ],
  'SshKey' => [
    'defaults' => ['json' => 'string', 'valueField' => 'all'],
    'jsonFormat' => false,
  ],
  'CoTAndCAgreement' => [
    'defaults' => ['json' => 'string', 'selection' => 'all', 'serialization' => 'json_array', 'valueField' => 'all'],
    'jsonFormat' => false,
    'fixedSelection' => 'all',
    'fixedSerialization' => 'json_array',
  ],
  'UnixClusterAccount' => [
    'defaults' => [],
    'jsonFormat' => true,
    'allFieldsFixArray' => true,
  ],
];

$config = [
  'valueFields' => $valueFields,
  'behaviour' => array_intersect_key($behaviour, $sourceOptions),
  'reservedName' => $vv_reserved_claim_name,
  'reservedMessage' => $label('information.Oa4mpClaims.reserved_name', [(string)$vv_reserved_claim_name]),
  'overrideMessage' => $label('information.Oa4mpClaims.standard_claim'),
];

// The standard claims OA4MP asserts itself, which a configured claim of the
// same name overrides, as the 7.0.0 form listed them.
$config['standardClaims'] = [
  'sub', 'iss', 'aud', 'token_id', 'email', 'given_name', 'family_name', 'name', 'idp', 'idp_name',
  'eppn', 'eptid', 'affiliation', 'ou', 'oidc', 'cert_subject_dn',
];

$field = function (string $id, string $title, string $desc, string $input, array $attrs = []): string {
  $li = '<li';

  foreach ($attrs as $name => $value) {
    $li .= ' ' . $name . '="' . h($value) . '"';
  }

  return $li . '><div class="field"><div class="field-name"><div class="field-title">'
    . '<label for="' . h($id) . '">' . h($title) . '</label></div>'
    . ($desc === '' ? '' : '<div class="field-desc">' . h($desc) . '</div>')
    . '</div><div class="field-info">' . $input . '</div></div></li>';
};
?>

<?= $this->Form->create($vv_obj, ['url' => $formUrl, 'id' => 'oa4mp-claim-form']) ?>
<?= $this->Form->hidden('oa4mp_oidc_client_id', ['value' => $clientId]) ?>

<ul id="<?= h($vv_action) ?>_Oa4mpClaims" class="fields form-list">
  <?= $field(
    'claim-name',
    $label('field.Oa4mpClaims.claim_name'),
    $label('field.Oa4mpClaims.claim_name.desc'),
    $this->Form->text('claim_name', ['id' => 'claim-name', 'required' => true])
      . '<div id="oa4mp-claim-name-override" class="oa4mp-claim-message" hidden></div>'
      . '<div id="oa4mp-claim-name-reserved" class="oa4mp-claim-message" role="alert" hidden></div>'
  ) ?>

  <?= $field(
    'source-model',
    $label('field.Oa4mpClaims.source_model'),
    $label('field.Oa4mpClaims.source_model.desc'),
    $this->Form->select('source_model', $sourceOptions, [
      'id' => 'source-model',
      'empty' => true,
      'value' => $current,
      'required' => true,
    ])
  ) ?>

  <?= $field(
    'source-model-claim-value-field',
    $label('field.Oa4mpClaims.source_model_claim_value_field'),
    $label('field.Oa4mpClaims.source_model_claim_value_field.desc'),
    $this->Form->select('source_model_claim_value_field', $valueFields[$current] ?? [], [
      'id' => 'source-model-claim-value-field',
      'empty' => true,
      'value' => (string)$vv_obj->get('source_model_claim_value_field'),
    ]),
    ['id' => 'oa4mp-claim-value-field']
  ) ?>

  <?php
  // Each source's constraints, shown only for that source.
  foreach (array_keys($sourceOptions) as $source) {
    foreach (ClaimSources::constraints(source: $source) as $constraintField => $spec) {
      $name = 'constraints.' . $source . '.' . $constraintField;
      $id = 'constraint-' . strtolower($source) . '-' . $constraintField;
      $value = $source === $current ? ($vv_constraint_values[$constraintField] ?? null) : null;
      $title = $label('field.Oa4mpClaims.constraint.' . $source . '.' . $constraintField);
      $desc = $label('field.Oa4mpClaims.constraint.' . $source . '.' . $constraintField . '.desc');

      if ($spec['kind'] === 'type') {
        $options = [ClaimSources::ALL_TYPES => $label('enumeration.ClaimConstraint.all_types')]
          + ($vv_type_choices[$source] ?? []);
        $input = $this->Form->select($name, $options, [
          'id' => $id,
          'empty' => true,
          'value' => $value ?? '',
        ]);
      } else {
        // As in 7.0.0, a new Claim's checkboxes start ticked, except group
        // ownership.
        $input = $this->Form->checkbox($name, [
          'id' => $id,
          'value' => $spec['checked'],
          'hiddenField' => $spec['unchecked'],
          'checked' => $value === null ? $source !== 'CoGroupMember' : $value === $spec['checked'],
          'data-oa4mp-constraint' => $constraintField,
        ]);
      }

      print $field($id, $title, $desc, $input, [
        'class' => 'oa4mp-claim-constraint',
        'data-oa4mp-source' => $source,
        'hidden' => 'hidden',
      ]);
    }
  }
  ?>

  <?= $field(
    'claim-value-selection',
    $label('field.Oa4mpClaims.claim_value_selection'),
    $label('field.Oa4mpClaims.claim_value_selection.desc'),
    $this->Form->select('claim_value_selection', [
      'first' => $label('enumeration.ClaimValueSelection.first'),
      'all' => $label('enumeration.ClaimValueSelection.all'),
    ], ['id' => 'claim-value-selection', 'empty' => true]),
    ['id' => 'oa4mp-claim-value-selection']
  ) ?>

  <?= $field(
    'claim-multiple-value-serialization',
    $label('field.Oa4mpClaims.claim_multiple_value_serialization'),
    $label('field.Oa4mpClaims.claim_multiple_value_serialization.desc'),
    $this->Form->select('claim_multiple_value_serialization', [
      'json_array' => $label('enumeration.ClaimSerialization.json_array'),
      'delimited_string' => $label('enumeration.ClaimSerialization.delimited_string'),
    ], ['id' => 'claim-multiple-value-serialization', 'empty' => true]),
    ['id' => 'oa4mp-claim-serialization']
  ) ?>

  <?= $field(
    'claim-value-string-serialization-delimiter',
    $label('field.Oa4mpClaims.claim_value_string_serialization_delimiter'),
    $label('field.Oa4mpClaims.claim_value_string_serialization_delimiter.desc'),
    $this->Form->text('claim_value_string_serialization_delimiter', [
      'id' => 'claim-value-string-serialization-delimiter',
    ]),
    ['id' => 'oa4mp-claim-delimiter']
  ) ?>

  <?= $field(
    'claim-value-json-format',
    $label('field.Oa4mpClaims.claim_value_json_format'),
    $label('field.Oa4mpClaims.claim_value_json_format.desc'),
    $this->Form->select('claim_value_json_format', [
      'string' => $label('enumeration.ClaimJsonFormat.string'),
      'number' => $label('enumeration.ClaimJsonFormat.number'),
    ], ['id' => 'claim-value-json-format', 'empty' => true]),
    ['id' => 'oa4mp-claim-json-format']
  ) ?>

  <li class="fields-submit">
    <div class="field">
      <div class="field-name"></div>
      <div class="field-info">
        <?= $this->Form->submit(__d('operation', 'save'), ['id' => 'oa4mp-claim-save']) ?>
      </div>
    </div>
  </li>
</ul>

<?= $this->Form->end() ?>

<script type="application/json" id="oa4mp-claims-config" nonce="<?= h($vv_js_nonce) ?>"><?=
  json_encode($config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)
?></script>
<?= $this->Html->script('Oa4mpClient.oa4mp-claims', ['nonce' => $vv_js_nonce]) ?>
