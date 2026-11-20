#!/usr/bin/env bash
# rpmbuild en EL10 fija los mtime de los archivos a la fecha del changelog (SOURCE_DATE_EPOCH),
# por lo que un archivo PHP actualizado puede conservar el mtime de la compilación anterior y el opcache
# de PHP-FPM (validate_timestamps) sigue ejecutando el código viejo hasta que php-fpm se
# reinicia (encontrado en un servidor real: una biblioteca de agenda corregida no se usó tras
# la actualización). El paquete del framework recarga php-fpm una vez por transacción
# siempre que algún paquete instale archivos bajo /var/www/html.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
trig=$(sed -n '/^%transfiletriggerin -- \/var\/www\/html/,/^%/p' "$spec")
check "transaction file trigger on /var/www/html" '[ -n "$trig" ]'
check "the trigger reloads php-fpm (opcache reset)" 'grep -q "systemctl try-reload-or-restart php-fpm" <<< "$trig"'
check "the trigger never fails the transaction" 'grep -q "|| :" <<< "$trig"'
exit $fail
