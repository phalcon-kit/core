# Bundled Incubator Mailer

Copy of `src/` from
[phalcon/incubator-mailer](https://github.com/phalcon/incubator-mailer) 3.0.0
(`ddbc874d3dc527cb29dfdc6264e9247fff535914`), under its BSD 3-Clause [license](LICENSE).

Upstream allows only PHPMailer 6, and every 6.x release has open security
advisories. Core ships these classes under their original names, declares that it
replaces the package, and requires PHPMailer 7.

One change from upstream, in `Message.php`: `attachmentData()` always attaches the
data. Upstream read the data as a file path when the name was `'0'` or empty. An
empty name is now rejected.

Do not add features here. When an upstream release allows PHPMailer 7, delete this
folder, the `replace` entry, and the `autoload` entry, then require the package
again.
