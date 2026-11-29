Upgrade from 1.x to 2.0
=======================

Requirements
------------

- PHP 8.1 or later, subject to Symfony's own PHP requirements.
- Symfony 6.4, 7 or 8. Applications still using Symfony 5.4 to 6.3 should stay on `nayzo/json-schema-validator-bundle:^1.0`.

1. Validation failure responses
-------------------------------

The built-in exception subscriber still returns JSON under `error.message`, but the message is now generic and there are no `error.details` or `error.field` fields. Remove client dependencies on those fields. The original diagnostic stays on the exception chain and may contain sensitive data.

Invalid responses now produce HTTP 500. The `validation_exception_status_code` setting only applies to invalid requests and must be in the 400 to 499 range. Its default is still 422.

Direct calls to `Validator::validate()` still return `true` or throw. The message of a `ValidationException` created by the validator is plain text, not a JSON document. Catch `ResponseValidationException` (a subclass of `ValidationException`) if you need to distinguish invalid output from invalid input. Use `getPrevious()` to inspect the underlying exception in server-side code.

2. What the default subscribers validate
----------------------------------------

Request validation now skips subrequests, like response validation already did. Response validation skips responses sent before `kernel.controller`, such as a 401 from an authentication listener, and responses produced by exception handlers. A response returned normally by a selected controller is still validated, regardless of its status.

The default response subscriber skips Symfony streamed and binary file responses. Direct validation of those Symfony responses throws `InvalidArgumentException`. This prevents the PSR bridge from reading the download or running a streaming callback before the response is sent.

Path parameters now use the matching OpenAPI path template and server prefix. Each parameter is percent-decoded once before validation.

3. Configuration and service wiring
-----------------------------------

- The `nayzo_json_schema_validator` alias, resource keys, subscriber flags, contract service IDs and `ValidationSubscriberSupportInterface` are unchanged.
- A support service can use a custom service ID. Configure only one support service per resource with enabled subscribers; competing supports now fail during container compilation.
- Unknown resource options are rejected. Correct misspelled keys, and give each resource a distinct name that yields a distinct contract ID and autowiring alias.
- `contract_file_path` must be a non-empty string. A missing, unreadable or non-regular file is reported by `ValidatorFactory::build()` when the contract is used, rather than by a check of the unresolved value during container compilation.
- Use `#[Target('ordersContract')]` for named contract injection. Injection based solely on an argument's name is deprecated as of Symfony 8.1.
- The bundle now uses `AbstractBundle`. If you invoked `DependencyInjection\Configuration` or `DependencyInjection\NayzoJsonSchemaValidatorExtension` directly, use the bundle's configuration hooks instead. The old extension class and `config/services.yaml` are removed. The support tag is still `nayzo.json_schema_validator.support`.
- If you extend the subscribers, the protected factory and contract properties are now read-only, and the contract is typed as `JsonSchemaValidatorContractInterface`. Pass dependencies through the parent constructor instead of replacing them afterwards.
