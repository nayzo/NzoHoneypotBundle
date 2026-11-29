Upgrade from 1.x to 2.0
=======================

Requirements
------------

- PHP 8.1 or later, subject to the PHP requirements of your Symfony version.
- Symfony 6.4, 7 or 8.
- Symfony form validation must be active. If you use a standalone form factory, add `ValidatorExtension`. Creating the field without it now fails explicitly instead of accepting submissions without checking the trap.

If you still run Symfony 4.4 or 5 on PHP 7, stay on version 1: `composer require nzo/honeypot-bundle:^1.2`. Version 1 cannot be installed with Symfony 6 because of its PHP 7 constraint.

Validation
----------

- `HoneypotType` rejects whitespace-only input by default. Empty or omitted fields are still valid.
- The `constraints` option adds to the built-in `Blank` check instead of replacing it. If you supplied your own `Blank` to change the message, remove it and use the `honeypot_message` option instead. To remove the check from a form, remove the honeypot field.
- The built-in check still runs in the `Default` and `honeypot` validation groups. If your form uses other groups, include `HoneypotType::HONEYPOT_GROUP`.
- If you override `HoneypotType::configureOptions()` in a subclass, add a `void` return type and call the parent method to retain the defaults.

Rendering
---------

- The default CSS now clips the input instead of moving it far off-screen. The input also has an `inert` attribute to keep it out of the focus order and prevent interaction. `attr` merges with the defaults; set individual attributes explicitly to override them.
- The field always renders with an empty value, including after a failed submission. If you relied on `data` or on the posted value being rendered back to the browser, update your form or template.
- Errors still bubble to the parent by default. Render the parent errors so a failed submission can be corrected and retried.

The package, form type class, Twig block prefix (`nzo_honeypot`) and `HONEYPOT_GROUP` constant keep their names. The bundle now registers the type as a private `form.type` service. If your app explicitly registers that same type under another service ID, remove the duplicate definition.
