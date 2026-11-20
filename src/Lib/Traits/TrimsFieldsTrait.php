<?php
/**
 * COmanage Registry Oa4mpClient Plugin Trims Fields Trait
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

use ArrayObject;
use Cake\Event\EventInterface;

/**
 * Trim surrounding whitespace from some fields before they are validated.
 *
 * A space pasted around a URL is never intended, and the URL rules reject
 * it. Trimming before validation means the value that is validated, sent to
 * the OA4MP server and stored is the same trimmed value, as in release 7.0.0
 * (cilogon/Oa4mpClient#48).
 *
 * The table using this trait names the fields with setTrimmedFields().
 */
trait TrimsFieldsTrait
{
  /**
   * The fields trimmed before validation.
   *
   * @var array<int, string>
   */
  protected array $trimmedFields = [];

  /**
   * Name the fields to trim before validation.
   *
   * @param array<int, string> $fields Field names
   * @return void
   */
  public function setTrimmedFields(array $fields): void
  {
    $this->trimmedFields = $fields;
  }

  /**
   * Trim the named fields of data about to be marshalled into an entity.
   *
   * @param EventInterface $event   Model.beforeMarshal event
   * @param ArrayObject    $data    Data to be marshalled
   * @param ArrayObject    $options Marshalling options
   * @return void
   */
  public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
  {
    foreach ($this->trimmedFields as $field) {
      if (isset($data[$field]) && is_string($data[$field])) {
        $data[$field] = trim($data[$field]);
      }
    }
  }
}
