<?php
/**
 * COmanage Registry Oa4mpClient Plugin AWS Region Enum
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

namespace Oa4mpClient\Lib\Enum;

/**
 * The AWS regions a DynamoDB configuration may name. The Registry 4 edition
 * used AwsRegionEnum from the DynamoProvisioner plugin; this edition carries
 * its own copy, with the same region codes, so it does not depend on
 * DynamoProvisioner's code. Framework-free.
 */
class AwsRegionEnum
{
  /**
   * Every region code, mapped to the label a page shows for it.
   *
   * @var array<string, string>
   */
  public const ALL = [
    'af-south-1' => 'Africa (Cape Town) af-south-1',
    'ap-east-1' => 'Asia Pacific (Hong Kong) ap-east-1',
    'ap-south-2' => 'Asia Pacific (Hyderabad) ap-south-2',
    'ap-southeast-3' => 'Asia Pacific (Jakarta) ap-southeast-3',
    'ap-southeast-4' => 'Asia Pacific (Melbourne) ap-southeast-4',
    'ap-south-1' => 'Asia Pacific (Mumbai) ap-south-1',
    'ap-northeast-3' => 'Asia Pacific (Osaka) ap-northeast-3',
    'ap-northeast-2' => 'Asia Pacific (Seoul) ap-northeast-2',
    'ap-southeast-1' => 'Asia Pacific (Singapore) ap-southeast-1',
    'ap-southeast-2' => 'Asia Pacific (Sydney) ap-southeast-2',
    'ap-northeast-1' => 'Asia Pacific (Tokyo) ap-northeast-1',
    'ca-west-1' => 'Canada (Calgary) ca-west-1',
    'ca-central-1' => 'Canada (Central) ca-central-1',
    'eu-central-1' => 'Europe (Frankfurt) eu-central-1',
    'eu-west-1' => 'Europe (Ireland) eu-west-1',
    'eu-west-2' => 'Europe (London) eu-west-2',
    'eu-south-1' => 'Europe (Milan) eu-south-1',
    'eu-west-3' => 'Europe (Paris) eu-west-3',
    'eu-south-2' => 'Europe (Spain) eu-south-2',
    'eu-north-1' => 'Europe (Stockholm) eu-north-1',
    'eu-central-2' => 'Europe (Zurich) eu-central-2',
    'il-central-1' => 'Israel (Tel Aviv) il-central-1',
    'me-south-1' => 'Middle East (Bahrain) me-south-1',
    'me-central-1' => 'Middle East (UAE) me-central-1',
    'sa-east-1' => 'South America (Sao Paulo) sa-east-1',
    'us-east-1' => 'US East (N. Virginia) us-east-1',
    'us-east-2' => 'US East (Ohio) us-east-2',
    'us-west-1' => 'US West (N. California) us-west-1',
    'us-west-2' => 'US West (Oregon) us-west-2',
  ];

  /**
   * The region codes, in the order of ALL.
   *
   * @return array<int, string>
   */
  public static function codes(): array
  {
    return array_keys(self::ALL);
  }
}
