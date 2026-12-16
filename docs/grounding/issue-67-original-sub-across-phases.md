# Grounding: keeping the original `sub` across OA4MP script phases (cilogon/Oa4mpClient#67)

Research date: 2026-11-10. OA4MP source: `github.com/ncsa/OA4MP` master at `06dc0a7`
(2026-11-06). Paths below are relative to that repository unless they name another one.

## Requirement

A client's `sub` claim may be populated from DynamoDB (a configured claim named `sub`), and
`dynamodb_claims.qdl` must still find the user's record in every phase it runs in
(`post_auth`, `post_refresh`, `post_token`, `post_user_info`; set by
`Model/Oa4mpClientOa4mpServer.php:1894-1898` in this repository).

## Observed on TEST (two probe runs)

- At `post_auth`, `claims.sub` is the CILogon subject and the record is found. The same run then
  writes the configured `sub`.
- At `post_token`, `claims.sub` is the configured value, the partition key is built from it, and no
  record is found. The client is refused (`access_denied`, or "User has no CO Person record" when
  a no-record URL is set).
- A value written into `xas.` at `post_auth` was gone at `post_token`. `proxy_claims.` was empty and
  `access_token.` / `refresh_token.` were undefined in both phases. No other claim carried the
  original subject.

## What the source says

### Where the original subject lives

- `IDTokenHandler.init` sets `sub` from `transaction.getUsername()` only when `sub` is absent
  (`server-loader/.../oauth2/claims/IDTokenHandler.java:126`). The username is never overwritten,
  but it is not exposed to scripts.
- The variables injected into a script are listed in
  `server-loader/.../qdl/scripting/QDLRuntimeEngine.java:397-426` and populated at `:446-610`.
  `access_control.` carries only `client_id`, `client_debug_on` and `admins.` (`:566-577`). No
  variable or QDL function in `server-loader/.../qdl/` exposes the transaction username.

### What a script can write that survives to the next phase

| State | Saved back to the transaction? | Evidence |
|---|---|---|
| `claims.` (ID-token handler) | Yes | `IDTokenHandler.handleResponse` -> `setUserMetaData` (`IDTokenHandler.java:228`); `saveState` at post_auth (`:477-480`) |
| `claim_sources.` | Yes | `IDTokenHandler.handleResponse` -> `transaction.setClaimsSources` |
| `flow_states.` | Yes, but fixed boolean keys | `HandlerRunner.handleSREResponse` (`oauth2/.../jwt/HandlerRunner.java:367`) |
| `xas.` from the ID-token handler | No | the line passing it is commented out (`IDTokenHandler.java:224`); `handleResponse` ignores it |
| `xas.` from the access-token handler | No (silently) | `AbstractAccessTokenHandler.handleResponse` calls `setExtendedAttributes` (`AbstractAccessTokenHandler.java:120`), but `AbstractPayloadHandler.setExtendedAttributes` only sets a field (`AbstractPayloadHandler.java:71`) that nothing reads |
| `xas.` from the server-wide script handler | No | `ServerQDLScriptHandler.handleResponse` saves claims, AT and RT data only (`ServerQDLScriptHandler.java:212-215`) |
| `access_token.` (access-token handler) | Yes, at post_auth | `setPayload` (`AbstractAccessTokenHandler.java:121`), `transaction.setATData` in `saveState` (`:452`); passed to later scripts when non-empty (`HandlerRunner.java:304`) |
| `refresh_token.` (refresh-token handler) | Documented as saved | `docs/server/manuals/scripting-hooks.html`: in a token handler "changes to them will be saved" |

### `xas.` is client input, not script state

`docs/server/manuals/extended-attributes.html`: extended attributes are `org.oa4mp:` request
parameters a client sends on any leg; they "simply replace what is there". They are accepted only
for clients with `ea_support` enabled (`OA2ServletUtils.processXAs`, `OA2ServletUtils.java:273`).
So even if `xas.` persisted, a client with `ea_support` could overwrite or forge a value stored
there; it must not hold a lookup key.

### Handler order within a phase

Handlers run ID token, then access token, then refresh token (`HandlerRunner.java:401`). The
ID-token script at `post_auth` therefore replaces `sub` before any access-token script in that
phase runs. `pre_auth` scripts run before `post_auth` (`HandlerRunner.java:119`), when `sub` is
still the username.

## Candidate mechanisms

1. **Copy claim.** The ID script copies the original subject into an extra claim at `post_auth`
   and looks up by it later. Works today with no OA4MP or cfg change; the extra claim is released
   in the ID token and at userinfo.
2. **Access-token payload stash.** Give the client an access-token handler (opaque `default` type,
   `OA2ClientUtils.java:398`) with a second script at `pre_auth` that copies `claims.sub` into
   `access_token.`; the ID script reads it in later phases. Relies on behavior inferred from source,
   not yet tested: that the pre_auth payload change survives to the post_auth `saveState`, and that
   refresh keeps it. Changes the cfg the plugin emits (cfg contract and sync check). For a JWT access
   token the stashed value would be released inside the token.
3. **OA4MP change.** Expose the transaction username to scripts, for example as
   `access_control.'username'` beside `client_id` (`QDLRuntimeEngine.java:566`). Small upstream
   change, needs an OA4MP release and deployment on every tier.
4. **Second DynamoDB key.** A second DynamoDB Provisioner key template so later phases can look the
   user up by the configured value. Only works when `sub` comes from an Identifier; a per-deployment
   provisioning change.

Rejected: `xas.` (not persisted; client-controlled), `proxy_claims.` (empty without proxying),
`claim_sources.` as a stash (sources are executed by OA4MP, so a fake source has side effects).
