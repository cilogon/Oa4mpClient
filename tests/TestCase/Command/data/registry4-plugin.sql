-- The Oa4mpClient plugin tables of a Registry 4 deployment at release 7.0.0,
-- built from Config/Schema/schema.xml for PostgreSQL (ADOdb I = integer,
-- C = varchar, L = boolean, X = text, T = timestamp), and sample rows.
--
-- The foreign keys into Registry 4's core tables (cm_cos, cm_co_groups) are
-- left out: the core tables are not part of this sample. ImportCommandTest
-- loads the file into a schema of its own and replaces each {{NAME}} before
-- running it: the CO and group ids are ones the test created in Registry 5,
-- as Transmogrify keeps CO and group ids, and {{RUN}} keeps the OA4MP client
-- IDs of one test apart from another's. Every credential is a placeholder.

CREATE TABLE cm_oa4mp_client_co_admin_clients (
  id serial PRIMARY KEY,
  co_id integer,
  manage_co_group_id integer,
  serverurl varchar(256),
  name varchar(256),
  issuer varchar(256),
  admin_identifier varchar(96),
  secret varchar(96),
  qdl_claim_source varchar(256),
  qdl_claim_process varchar(256),
  created timestamp,
  modified timestamp
);
CREATE INDEX oa4mp_client_co_admin_clients_i1 ON cm_oa4mp_client_co_admin_clients (co_id);

CREATE TABLE cm_oa4mp_client_co_named_configs (
  id serial PRIMARY KEY,
  admin_id integer REFERENCES cm_oa4mp_client_co_admin_clients(id),
  config_name varchar(256),
  description text,
  config text,
  created timestamp,
  modified timestamp
);
CREATE INDEX oa4mp_client_co_named_config_i1 ON cm_oa4mp_client_co_named_configs (admin_id);

CREATE TABLE cm_oa4mp_client_co_oidc_clients (
  id serial PRIMARY KEY,
  admin_id integer REFERENCES cm_oa4mp_client_co_admin_clients(id),
  oa4mp_identifier varchar(96),
  name varchar(64),
  home_url varchar(256),
  error_url varchar(256),
  proxy_limited boolean,
  refresh_token_lifetime integer,
  public_client boolean,
  named_config_id integer REFERENCES cm_oa4mp_client_co_named_configs(id),
  oa4mp_server_extra text,
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_co_oidc_clients_i1 ON cm_oa4mp_client_co_oidc_clients (admin_id, oa4mp_identifier);

CREATE TABLE cm_oa4mp_client_co_callbacks (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  url varchar(256),
  created timestamp,
  modified timestamp
);
CREATE INDEX oa4mp_client_co_callbacks_i1 ON cm_oa4mp_client_co_callbacks (client_id, url);

CREATE TABLE cm_oa4mp_client_co_ldap_configs (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  admin_id integer REFERENCES cm_oa4mp_client_co_admin_clients(id),
  enabled boolean,
  authorization_type varchar(32),
  serverurl varchar(256),
  binddn varchar(128),
  password varchar(64),
  basedn varchar(128),
  search_name varchar(64),
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_co_ldap_configs_i1 ON cm_oa4mp_client_co_ldap_configs (client_id);

CREATE TABLE cm_oa4mp_client_co_search_attributes (
  id serial PRIMARY KEY,
  ldap_id integer REFERENCES cm_oa4mp_client_co_ldap_configs(id),
  name varchar(64),
  return_as_list boolean,
  return_name varchar(64),
  claim_id integer,
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_co_search_attributes_i1 ON cm_oa4mp_client_co_search_attributes (ldap_id, return_name);

CREATE TABLE cm_oa4mp_client_co_scopes (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  named_config_id integer REFERENCES cm_oa4mp_client_co_named_configs(id),
  scope varchar(64),
  created timestamp,
  modified timestamp
);
CREATE INDEX oa4mp_client_co_scopes_i1 ON cm_oa4mp_client_co_scopes (client_id, scope);
CREATE INDEX oa4mp_client_co_scopes_i2 ON cm_oa4mp_client_co_scopes (named_config_id, scope);

CREATE TABLE cm_oa4mp_client_co_email_addresses (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  admin_id integer REFERENCES cm_oa4mp_client_co_admin_clients(id),
  mail varchar(256),
  created timestamp,
  modified timestamp
);
CREATE INDEX oa4mp_client_co_email_addresses_i1 ON cm_oa4mp_client_co_email_addresses (client_id, admin_id, mail);

CREATE TABLE cm_oa4mp_client_dynamo_configs (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  admin_id integer REFERENCES cm_oa4mp_client_co_admin_clients(id),
  aws_region varchar(64),
  aws_access_key_id varchar(64),
  aws_secret_access_key varchar(64),
  table_name varchar(256),
  partition_key varchar(256),
  partition_key_template varchar(256),
  partition_key_claim_name varchar(256),
  sort_key varchar(256),
  sort_key_template varchar(256),
  created timestamp,
  modified timestamp
);

CREATE TABLE cm_oa4mp_client_claims (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  claim_name varchar(256),
  source_model varchar(64),
  source_model_claim_value_field varchar(64),
  claim_value_selection varchar(64),
  claim_value_json_format varchar(32),
  claim_multiple_value_serialization varchar(32),
  claim_value_string_serialization_delimiter varchar(32),
  created timestamp,
  modified timestamp
);

CREATE TABLE cm_oa4mp_client_claim_constraints (
  id serial PRIMARY KEY,
  claim_id integer REFERENCES cm_oa4mp_client_claims(id),
  constraint_field varchar(64),
  constraint_value varchar(64),
  created timestamp,
  modified timestamp
);

CREATE TABLE cm_oa4mp_client_refresh_tokens (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  token_lifetime integer,
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_refresh_tokens_i1 ON cm_oa4mp_client_refresh_tokens (client_id);

CREATE TABLE cm_oa4mp_client_access_tokens (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  is_jwt boolean,
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_access_tokens_i1 ON cm_oa4mp_client_access_tokens (client_id);

CREATE TABLE cm_oa4mp_client_authorizations (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  authz_co_group_id integer,
  require_active boolean,
  authz_group_redirect_url varchar(512),
  require_active_redirect_url varchar(512),
  no_record_redirect_url varchar(512),
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_authorizations_i1 ON cm_oa4mp_client_authorizations (client_id);

CREATE TABLE cm_oa4mp_client_access_controls (
  id serial PRIMARY KEY,
  client_id integer REFERENCES cm_oa4mp_client_co_oidc_clients(id),
  co_group_id integer,
  created timestamp,
  modified timestamp
);
CREATE UNIQUE INDEX oa4mp_client_access_controls_i1 ON cm_oa4mp_client_access_controls (client_id);

-- One Admin client with a contact email, a DynamoDB Default configuration
-- and a Named configuration.
INSERT INTO cm_oa4mp_client_co_admin_clients
  (id, co_id, manage_co_group_id, serverurl, name, issuer, admin_identifier, secret,
   qdl_claim_source, qdl_claim_process, created, modified)
VALUES
  (1, {{CO_ID}}, {{MANAGE_GROUP_ID}}, 'https://oa4mp.example.org/oauth2/oidc-cm', 'Registry 4 sample admin client',
   'https://oa4mp.example.org', 'admin:r4-{{RUN}}', 'placeholder-r4-admin-secret-{{RUN}}',
   'COmanageRegistry/default/dynamodb_claims.qdl', NULL, now(), now());

INSERT INTO cm_oa4mp_client_co_email_addresses (id, client_id, admin_id, mail, created, modified)
VALUES (1, NULL, 1, 'oa4mp-ops@example.org', now(), now());

INSERT INTO cm_oa4mp_client_dynamo_configs
  (id, client_id, admin_id, aws_region, aws_access_key_id, aws_secret_access_key, table_name,
   partition_key, partition_key_template, partition_key_claim_name, sort_key, sort_key_template, created, modified)
VALUES
  (1, NULL, 1, 'us-east-2', 'placeholder-r4-access-key-id-{{RUN}}', 'placeholder-r4-aws-secret-{{RUN}}',
   'placeholder-table', 'PartitionKey', 'identifier#oidcsub#%%CLAIM_VALUE%%', 'sub', NULL, NULL, now(), now());

INSERT INTO cm_oa4mp_client_co_named_configs (id, admin_id, config_name, description, config, created, modified)
VALUES
  (1, 1, 'r4-named', 'A Named configuration from Registry 4',
   '{"tokens":{"identity":{"type":"identity","qdl":{"load":"COmanageRegistry/default/named.qdl"}}}}', now(), now());

INSERT INTO cm_oa4mp_client_co_scopes (id, client_id, named_config_id, scope, created, modified)
VALUES
  (1, NULL, 1, 'openid', now(), now()),
  (2, NULL, 1, 'email', now(), now());

-- Client 1: confidential, with every setting.
INSERT INTO cm_oa4mp_client_co_oidc_clients
  (id, admin_id, oa4mp_identifier, name, home_url, error_url, proxy_limited, refresh_token_lifetime,
   public_client, named_config_id, oa4mp_server_extra, created, modified)
VALUES
  (1, 1, 'cilogon:/client_id/r4-{{RUN}}-1', 'Registry 4 full client', 'https://full.example.org/', NULL, false, NULL,
   false, NULL, NULL, now(), now());

INSERT INTO cm_oa4mp_client_co_callbacks (id, client_id, url, created, modified)
VALUES
  (1, 1, 'https://full.example.org/callback', now(), now()),
  (2, 1, 'https://full.example.org/other', now(), now());

INSERT INTO cm_oa4mp_client_co_scopes (id, client_id, named_config_id, scope, created, modified)
VALUES
  (3, 1, NULL, 'openid', now(), now()),
  (4, 1, NULL, 'email', now(), now()),
  (5, 1, NULL, 'profile', now(), now());

INSERT INTO cm_oa4mp_client_co_email_addresses (id, client_id, admin_id, mail, created, modified)
VALUES (2, 1, NULL, 'full-owner@example.org', now(), now());

INSERT INTO cm_oa4mp_client_access_tokens (id, client_id, is_jwt, created, modified)
VALUES (1, 1, true, now(), now());

INSERT INTO cm_oa4mp_client_refresh_tokens (id, client_id, token_lifetime, created, modified)
VALUES (1, 1, 3600, now(), now());

INSERT INTO cm_oa4mp_client_authorizations
  (id, client_id, authz_co_group_id, require_active, authz_group_redirect_url, require_active_redirect_url,
   no_record_redirect_url, created, modified)
VALUES
  (1, 1, {{AUTHZ_GROUP_ID}}, true, 'https://full.example.org/not-a-member',
   'https://full.example.org/not-active', 'https://full.example.org/no-record', now(), now());

INSERT INTO cm_oa4mp_client_access_controls (id, client_id, co_group_id, created, modified)
VALUES (1, 1, {{EDITOR_GROUP_ID}}, now(), now());

INSERT INTO cm_oa4mp_client_dynamo_configs
  (id, client_id, admin_id, aws_region, aws_access_key_id, aws_secret_access_key, table_name,
   partition_key, partition_key_template, partition_key_claim_name, sort_key, sort_key_template, created, modified)
VALUES
  (2, 1, NULL, 'us-east-2', 'placeholder-r4-access-key-id-{{RUN}}', 'placeholder-r4-aws-secret-{{RUN}}',
   'placeholder-table', 'PartitionKey', 'identifier#oidcsub#%%CLAIM_VALUE%%', 'sub', NULL, NULL, now(), now());

INSERT INTO cm_oa4mp_client_claims
  (id, client_id, claim_name, source_model, source_model_claim_value_field, claim_value_selection,
   claim_value_json_format, claim_multiple_value_serialization, claim_value_string_serialization_delimiter,
   created, modified)
VALUES
  (1, 1, 'name', 'Name', 'all', 'first', 'string', NULL, NULL, now(), now()),
  (2, 1, 'isMemberOf', 'CoGroupMember', 'member', 'all', 'string', 'json_array', NULL, now(), now()),
  (3, 1, 'eppn', 'Identifier', 'identifier', 'first', 'string', NULL, NULL, now(), now());

INSERT INTO cm_oa4mp_client_claim_constraints (id, claim_id, constraint_field, constraint_value, created, modified)
VALUES
  (1, 1, 'type', 'official', now(), now()),
  (2, 1, 'primary', 'true', now(), now()),
  (3, 3, 'type', 'network', now(), now());

-- Client 2: public, with only the openid scope.
INSERT INTO cm_oa4mp_client_co_oidc_clients
  (id, admin_id, oa4mp_identifier, name, home_url, error_url, proxy_limited, refresh_token_lifetime,
   public_client, named_config_id, oa4mp_server_extra, created, modified)
VALUES
  (2, 1, 'cilogon:/client_id/r4-{{RUN}}-2', 'Registry 4 public client', 'https://public.example.org/', NULL, false, NULL,
   true, NULL, NULL, now(), now());

INSERT INTO cm_oa4mp_client_co_callbacks (id, client_id, url, created, modified)
VALUES (3, 2, 'https://public.example.org/callback', now(), now());

INSERT INTO cm_oa4mp_client_co_scopes (id, client_id, named_config_id, scope, created, modified)
VALUES (6, 2, NULL, 'openid', now(), now());

INSERT INTO cm_oa4mp_client_co_email_addresses (id, client_id, admin_id, mail, created, modified)
VALUES (3, 2, NULL, 'public-owner@example.org', now(), now());

-- Settings that travel only in the cfg, which OA4MP refuses on a public
-- client; 7.0.0 kept them. The import leaves them out.
INSERT INTO cm_oa4mp_client_access_tokens (id, client_id, is_jwt, created, modified)
VALUES (11, 2, false, now(), now());

INSERT INTO cm_oa4mp_client_authorizations (id, client_id, authz_co_group_id, require_active, created, modified)
VALUES (11, 2, NULL, true, now(), now());

INSERT INTO cm_oa4mp_client_claims
  (id, client_id, claim_name, source_model, source_model_claim_value_field, claim_value_selection,
   claim_value_json_format, created, modified)
VALUES (11, 2, 'email', 'EmailAddress', 'mail', 'first', 'string', now(), now());

-- Client 3: uses the Named configuration, and still carries the deprecated
-- refresh token lifetime with no refresh token record.
INSERT INTO cm_oa4mp_client_co_oidc_clients
  (id, admin_id, oa4mp_identifier, name, home_url, error_url, proxy_limited, refresh_token_lifetime,
   public_client, named_config_id, oa4mp_server_extra, created, modified)
VALUES
  (3, 1, 'cilogon:/client_id/r4-{{RUN}}-3', 'Registry 4 named client', 'https://named.example.org/', NULL, false, 7200,
   false, 1, '{"rt_grace_period":0}', now(), now());

INSERT INTO cm_oa4mp_client_co_callbacks (id, client_id, url, created, modified)
VALUES (4, 3, 'https://named.example.org/callback', now(), now());

INSERT INTO cm_oa4mp_client_co_email_addresses (id, client_id, admin_id, mail, created, modified)
VALUES (4, 3, NULL, 'named-owner@example.org', now(), now());

-- What the client held before the Named configuration was applied, which
-- 7.0.0 left behind. The import leaves out the scope, authorization and
-- claim, which the Named configuration replaces, and carries the access
-- token setting, which OA4MP still applies: the client gets JWT access
-- tokens. The claim takes the name the DynamoDB claims script keeps for the
-- key claim, which only a carried claim is refused for.
INSERT INTO cm_oa4mp_client_co_scopes (id, client_id, named_config_id, scope, created, modified)
VALUES (10, 3, NULL, 'profile', now(), now());

INSERT INTO cm_oa4mp_client_access_tokens (id, client_id, is_jwt, created, modified)
VALUES (10, 3, true, now(), now());

INSERT INTO cm_oa4mp_client_authorizations (id, client_id, authz_co_group_id, require_active, created, modified)
VALUES (10, 3, {{AUTHZ_GROUP_ID}}, true, now(), now());

INSERT INTO cm_oa4mp_client_claims
  (id, client_id, claim_name, source_model, source_model_claim_value_field, claim_value_selection,
   claim_value_json_format, created, modified)
VALUES (10, 3, 'cilogon_sub', 'Identifier', 'identifier', 'first', 'string', now(), now());

INSERT INTO cm_oa4mp_client_claim_constraints (id, claim_id, constraint_field, constraint_value, created, modified)
VALUES (10, 10, 'type', 'network', now(), now());

INSERT INTO cm_oa4mp_client_dynamo_configs
  (id, client_id, admin_id, aws_region, aws_access_key_id, aws_secret_access_key, table_name,
   partition_key, partition_key_template, partition_key_claim_name, sort_key, sort_key_template, created, modified)
VALUES
  (3, 3, NULL, 'us-east-2', 'placeholder-r4-access-key-id-{{RUN}}', 'placeholder-r4-aws-secret-{{RUN}}',
   'placeholder-table', 'PartitionKey', 'identifier#oidcsub#%%CLAIM_VALUE%%', 'sub', NULL, NULL, now(), now());

-- Keep the sequences past the ids above, so rows a test adds get fresh ids.
SELECT setval(pg_get_serial_sequence(t, 'id'), 100) FROM unnest(ARRAY[
  'cm_oa4mp_client_co_admin_clients', 'cm_oa4mp_client_co_named_configs', 'cm_oa4mp_client_co_oidc_clients',
  'cm_oa4mp_client_co_callbacks', 'cm_oa4mp_client_co_ldap_configs', 'cm_oa4mp_client_co_search_attributes',
  'cm_oa4mp_client_co_scopes', 'cm_oa4mp_client_co_email_addresses', 'cm_oa4mp_client_dynamo_configs',
  'cm_oa4mp_client_claims', 'cm_oa4mp_client_claim_constraints', 'cm_oa4mp_client_refresh_tokens',
  'cm_oa4mp_client_access_tokens', 'cm_oa4mp_client_authorizations', 'cm_oa4mp_client_access_controls'
]) AS t;
