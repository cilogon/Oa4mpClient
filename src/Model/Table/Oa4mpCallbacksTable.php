<?php
/**
 * COmanage Registry Oa4mpClient Plugin Callbacks Table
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

namespace Oa4mpClient\Model\Table;

use App\Controller\Component\RegistryAuthComponent;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\ServerRequest;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Oa4mpClient\Lib\Authz\RoleResolver;

/**
 * The Callback URLs of an OIDC client, on a tab of the client's page.
 */
class Oa4mpCallbacksTable extends Table
{
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \Oa4mpClient\Lib\Traits\TrimsFieldsTrait;

  /**
   * Perform Cake Model initialization.
   *
   * @param array $config Configuration options passed to constructor
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    $this->belongsTo('Oa4mpClient.Oa4mpOidcClients');

    $this->setDisplayField('url');

    $this->setPrimaryLink('Oa4mpClient.oa4mp_oidc_client_id');
    $this->setRequiresCO(true);

    $this->setTrimmedFields([
      'url',
    ]);

    // Whoever may manage the OIDC client may manage its Callbacks, as in
    // release 7.0.0; the role resolver answers. A page about one Callback is
    // judged by the client that Callback belongs to, and the list and add
    // pages by the client the request names. The REST API gets no
    // permissions at all.
    $this->setPermissions(function (
      ServerRequest $request,
      RegistryAuthComponent $auth,
      ?int $id,
      string $context
    ): array {
      if ($context !== 'ui') {
        return ['entity' => [], 'table' => []];
      }

      $resolver = new RoleResolver(auth: $auth);
      $clientId = null;

      // Registry asks with id 0 for a page about no particular record.
      if (!empty($id)) {
        try {
          $clientId = (int)$this->get($id)->get('oa4mp_oidc_client_id');
        } catch (RecordNotFoundException) {
          $clientId = null;
        }
      }

      $mayManage = $clientId !== null
        && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'manage', id: $clientId);

      // Only a request for this table names its client in the primary link.
      try {
        $link = $auth->getController()->getPrimaryLink(true);
      } catch (\RuntimeException) {
        $link = new \stdClass();
      }

      $linkClientId = ($link->attr ?? null) === 'oa4mp_oidc_client_id' && !empty($link->value)
        ? (int)$link->value
        : null;

      $mayManageLinked = $linkClientId !== null
        && $resolver->allows(subject: RoleResolver::OIDC_CLIENT, action: 'manage', id: $linkClientId);

      return [
        'entity' => [
          'delete' => $mayManage,
          'edit' => $mayManage,
          'view' => $mayManage,
        ],
        'table' => [
          'add' => $mayManageLinked,
          'index' => $mayManageLinked,
        ],
      ];
    });
  }

  /**
   * Define application rules.
   *
   * @param RulesChecker $rules RulesChecker
   * @return RulesChecker       RulesChecker
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // AR-Oa4mpCallback-1 A Callback URL appears at most once on an OIDC
    // client.
    $rules->add(
      $rules->isUnique(
        ['oa4mp_oidc_client_id', 'url'],
        __d('oa4mp_client', 'error.Oa4mpCallbacks.duplicate')
      ),
      'callbackUnique',
      ['errorField' => 'url']
    );

    return $rules;
  }

  /**
   * Set validation rules.
   *
   * @param Validator $validator Validator
   * @return Validator           Validator
   */
  public function validationDefault(Validator $validator): Validator
  {
    $schema = $this->getSchema();

    $validator->add('oa4mp_oidc_client_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('oa4mp_oidc_client_id');

    $validator->requirePresence('url', 'create');
    $validator->add('url', [
      'callback' => [
        'rule' => [$this, 'validateCallbackUri'],
      ],
    ]);
    $this->registerStringValidation($validator, $schema, 'url', true, validateInput: false);

    return $validator;
  }

  /**
   * Validation rule: the value is a Callback URL OA4MP accepts, as release
   * 7.0.0 decides it.
   *
   * No wildcards; of the URNs only the OAuth 2.0 out-of-band ones; a URL PHP
   * accepts, with none of a list of schemes that cannot receive a redirect;
   * or a private-use URI scheme that is a reversed domain name (RFC 8252,
   * section 7.1).
   *
   * @param mixed                $value   Value to check
   * @param array<string, mixed> $context Validation context
   * @return bool|string                  true, or the reason the URL is refused
   */
  public function validateCallbackUri(mixed $value, array $context): bool|string
  {
    if (!is_string($value)) {
      return __d('oa4mp_client', 'error.Oa4mpCallbacks.default');
    }

    $invalidSchemes = ['file', 'ftp', 'gopher', 'ldap', 'ldaps', 'mailto', 'news', 'telnet', 'ssh'];

    if (str_contains($value, '*')) {
      return __d('oa4mp_client', 'error.Oa4mpCallbacks.wildcards');
    }

    if (str_starts_with($value, 'urn:')) {
      if ($value === 'urn:ietf:wg:oauth:2.0:oob' || $value === 'urn:ietf:wg:oauth:2.0:oob:auto') {
        return true;
      }

      return __d('oa4mp_client', 'error.Oa4mpCallbacks.urn');
    }

    if (filter_var($value, FILTER_VALIDATE_URL)) {
      if (in_array(parse_url($value, PHP_URL_SCHEME), $invalidSchemes, true)) {
        return __d('oa4mp_client', 'error.Oa4mpCallbacks.scheme');
      }

      return true;
    }

    $exploded = explode(':/', $value, 2);

    if (count($exploded) !== 2) {
      return __d('oa4mp_client', 'error.Oa4mpCallbacks.domain');
    }

    [$reverseDomain, $path] = $exploded;

    if (!preg_match('/^([a-z\d](-*[a-z\d])*)(\.([a-z\d](-*[a-z\d])*))*$/', $reverseDomain)) {
      return __d('oa4mp_client', 'error.Oa4mpCallbacks.domain');
    }

    if (filter_var('http://localhost/' . $path, FILTER_VALIDATE_URL)) {
      return true;
    }

    return __d('oa4mp_client', 'error.Oa4mpCallbacks.default');
  }
}
