#!/bin/bash

# "-------------------------------------------"
# "Configuring sudo"
# "-------------------------------------------"
# Services are managed only through /usr/sbin/tlania-service with the anchored rule of
# /etc/sudoers.d/tlania (tlania-framework package); this script adds no service rule.

if ! grep "asterisk ALL = NOPASSWD: /sbin/shutdown" /etc/sudoers >/dev/null 2>&1; then
	echo "asterisk ALL = NOPASSWD: /sbin/shutdown" >> /etc/sudoers
	echo "asterisk ALL = NOPASSWD: /sbin/shutdown added to /etc/sudoers"
fi
