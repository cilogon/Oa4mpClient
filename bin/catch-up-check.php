<?php
/**
 * COmanage Registry Oa4mpClient Plugin Catch-up Check Command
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

// Check docs/catch-up.md against the Registry 4 line's main branch: every
// change on main after release 7.0.0 must be recorded as ported or not
// applicable. Changes to cfg_contract.json are listed separately.
//
// Usage: php bin/catch-up-check.php <the Registry 4 line's main, as a commit-ish>
//
// The commit-ish and the tag 7.0.0 must both exist in this checkout, for
// example after git fetch upstream, with the commit-ish upstream/main.
// Exit status: 0 level with main, 1 not level, 64 usage or git error.

declare(strict_types=1);

require __DIR__ . '/lib/CatchUpCheck.php';

exit(\Oa4mpClient\Tool\CatchUpCheck::main($argv));
