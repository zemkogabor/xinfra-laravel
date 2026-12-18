# Changelog

## 1.1.0 - 2026-12-18

- The `X-Request-Id` header of the request is sent as the `request_id` tag, so xInfra can link the
  events to the access log line of the same request. Only id-like values (8-128 characters of
  letters, digits, `.`, `_` and `-`) are used, and a `request_id` tag you set yourself is kept.

## 1.0.0 - 2026-09-27

- First release
