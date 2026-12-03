#!/bin/bash

# "-------------------------------------------"
# "Configuring sudo"
# "-------------------------------------------"
# Los servicios se administran solo mediante /usr/sbin/tlania-service con la regla anclada de
# /etc/sudoers.d/tlania (paquete tlania-framework); este script no agrega ninguna regla de servicio.

if ! grep "asterisk ALL = NOPASSWD: /sbin/shutdown" /etc/sudoers >/dev/null 2>&1; then
	echo "asterisk ALL = NOPASSWD: /sbin/shutdown" >> /etc/sudoers
	echo "asterisk ALL = NOPASSWD: /sbin/shutdown added to /etc/sudoers"
fi
