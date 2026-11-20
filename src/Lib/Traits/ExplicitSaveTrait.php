<?php
/**
 * COmanage Registry Oa4mpClient Plugin Explicit Save Trait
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

namespace Oa4mpClient\Lib\Traits;

use App\Lib\Util\StringUtilities;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\Utility\Hash;

/**
 * Saves for plugin pages that never trust posted identifiers.
 *
 * Registry 5's standard add and edit accept every posted column. A plugin
 * page instead copies only the named settings from the posted form onto a
 * record whose id and parent key the controller took from the stored record,
 * and renders Registry's standard form again when the save fails.
 *
 * The controller using this trait extends Registry's StandardController.
 */
trait ExplicitSaveTrait
{
  /**
   * Copy named settings from the posted form onto an entity and validate
   * them. Every other posted field is ignored. A secret field posted blank
   * keeps its stored value.
   *
   * @param EntityInterface    $entity   The entity to update
   * @param array<int, string> $fields   The settings the page edits
   * @param array<int, string> $secrets  Those of $fields that are write-only
   * @param string             $validate The validation set to apply
   * @return EntityInterface             The patched entity
   */
  protected function patchSettings(
    EntityInterface $entity,
    array $fields,
    array $secrets,
    string $validate = 'default'
  ): EntityInterface {
    $posted = $this->getRequest()->getData();
    $data = [];

    foreach ($fields as $field) {
      $value = $posted[$field] ?? '';
      $value = is_scalar($value) ? (string)$value : '';

      if ($value === '' && in_array($field, $secrets, true) && !empty($entity->get($field))) {
        continue;
      }

      $data[$field] = $value;
    }

    return $this->getCurrentTable()->patchEntity($entity, $data, [
      'accessibleFields' => array_fill_keys($fields, true),
      'validate' => $validate,
    ]);
  }

  /**
   * Flash the errors a failed save left on an entity.
   *
   * @param EntityInterface    $entity The entity that failed to save
   * @param array<int, string> $skip   Fields whose errors are already shown
   *                                   under another field
   * @return void
   */
  protected function flashErrors(EntityInterface $entity, array $skip = []): void
  {
    $errors = [];

    foreach (Hash::flatten(array_diff_key($entity->getErrors(), array_flip($skip))) as $path => $message) {
      $errors[] = __d('error', 'flash', [explode('.', $path)[0], $message]);
    }

    if (empty($errors)) {
      $this->Flash->error(__d('error', 'save', [$this->getName()]));

      return;
    }

    $this->Flash->error(__d('error', 'fields', [implode(',', $errors)]));
  }

  /**
   * Render Registry's standard form for an entity, as StandardController
   * does for add and edit, keeping what was typed and the validation errors.
   *
   * @param EntityInterface $entity The entity to render
   * @param string          $action add or edit
   * @return Response|null
   */
  protected function renderForm(EntityInterface $entity, string $action): ?Response
  {
    $table = $this->getCurrentTable();

    $this->set('vv_obj', $entity);

    if (!$entity->isNew()) {
      $this->set('vv_permission_view', $this->RegistryAuth->calculatePermissionsForView($action, (int)$entity->id));
    }

    $this->getPrimaryLink(true);
    $this->populateAutoViewVars($entity);

    [$title, $supertitle, $subtitle] = StringUtilities::entityAndActionToTitle(
      $entity,
      $table->getRegistryAlias(),
      $action
    );
    $this->set('vv_title', $title);
    $this->set('vv_supertitle', $supertitle);
    $this->set('vv_subtitle', $subtitle);

    return $this->render('/Standard/add-edit-view');
  }
}
