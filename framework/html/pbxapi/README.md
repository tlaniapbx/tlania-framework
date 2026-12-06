# Tabla de contenido

1. [Instalación](#installation)
2. [Uso](#usage)
	1. [Autenticación](#authentication)
	2. [Extensiones](#extensions)
		1. [Consultar todas](#extensions_retrieve_all)
		2. [Consultar una](#extensions_retrieve_one)
		3. [Crear con asignación automática de extensión](#extensions_insert)
		4. [Crear indicando el número de extensión](#extensions_insertspecify)
		5. [Actualizar](#extensions_update)
		6. [Eliminar](#extensions_delete)
	3. [Grupos de timbrado](#ringgroups)
		1. [Consultar todos](#ringgroups_retrieve_all)
		2. [Consultar uno](#ringgroups_retrieve_one)
		3. [Crear con asignación automática de extensión](#ringgroups_insert)
		4. [Crear indicando el número de extensión](#ringgroups_insertspecify)
		5. [Actualizar](#ringgroups_update)
		6. [Eliminar](#ringgroups_delete)

***

<a name='installation'></a>
## INSTALACIÓN

El paquete `tlania-framework` ya instala y habilita `/etc/apache2/conf-available/tlania-htaccess.conf` (con `a2enconf`), que incluye el bloque siguiente para la API:

```
<Directory "/var/www/html/pbxapi">
    AllowOverride All
</Directory>
```

Si ese bloque falta en su instalación, agréguelo a ese archivo y recargue el servidor web:

> systemctl reload apache2

Es necesario crear una vista nueva en MySQL:

>``` mysql -u root -p -e "CREATE OR REPLACE VIEW `alldestinations` AS select `users`.`extension` AS `extension`,`users`.`name` AS `name`,'from-did-direct' AS `context`,'extension' AS `type` from `users` union select `queues_config`.`extension` AS `extension`,`queues_config`.`descr` AS `descr`,'ext-queues' AS `context`,'queue' AS `type` from `queues_config` union select `ringgroups`.`grpnum` AS `grpnum`,`ringgroups`.`description` AS `description`,'ext-group' AS `context`,'ringgroup' AS `type` from `ringgroups`"```

Algunas tablas requieren una actualización:

> ``` mysql -u root -p -e "ALTER TABLE devices ADD primary key (id);" ```

> ``` mysql -u root -p -e "ALTER TABLE users ADD PRIMARY KEY (extension);" ```

Cree el archivo:

/usr/share/tlania/privileged/applychanges

con el contenido siguiente:

```
#!/usr/bin/php
<?php

if(is_executable("/usr/sbin/amportal")) {
    system('/usr/sbin/amportal a r');

}
exit(0);

?>
```

***

<a name='usage'></a>
## USO

Para realizar acciones, envíe solicitudes GET, POST, PUT y DELETE a `http://suservidor/pbxapi/recurso`. Como en cualquier
API REST, puede indicar un ID para consultar o actuar sobre un elemento en particular, con la forma `http://suservidor/pbxapi/recurso/id`.

Los verbos que aceptan el ID del elemento son GET, DELETE y PUT.

Así puede consultar, eliminar o actualizar un elemento en particular.

POST no admite un ID, porque crea un recurso nuevo con el siguiente ID disponible y devuelve un encabezado `Location` con el ID recién creado.

<a name='authentication'></a>
### Autenticación

Antes de hacer cualquier otra cosa debe obtener un token de acceso para que se le permita usar los recursos. Para ello,
envíe una solicitud POST a _/pbxapi/authenticate_ con el usuario administrador y su contraseña como variables POST.

*Ejemplo*

>curl -k -X POST --data 'user=admin&password=yourpassword' https://localhost/pbxapi/authenticate

La contraseña puede ser la de la interfaz web del usuario `admin` o la del administrador de AMI de este sistema
(`amiadminpwd` en `/etc/tlania.conf`). Si `admin` tiene activada la autenticación de dos factores (módulo sec_2fa) y
usa la contraseña web, agregue también el campo `code` con el código vigente de su aplicación de autenticación:

>curl -k -X POST --data 'user=admin&password=yourpassword&code=123456' https://localhost/pbxapi/authenticate

Sin el código, con un código incorrecto o si el módulo sec_2fa no está disponible, la respuesta es `403 Forbidden`.
La contraseña de AMI no pide código, salvo que sea también la contraseña web de `admin`: entonces el código se exige igual. Cada intento fallido queda en `/var/log/tlania/audit.log` con la misma línea que
un inicio de sesión web fallido, de modo que Fail2Ban también bloquea los intentos repetidos por la API.

*Respuesta*

```json
{ 
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpYXQiOjE1MjExMTQyODksImV4cCI6MTUyMTIwMDY4OSwiZGF0YSI6eyJuYW1lIjoiYWRtaW4ifX0.5cF825r08UHsaw9odM3up9l4oiEZF7ufGaa6xjZl9H4",
  "expires_in": 86400,
  "refresh_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpYXQiOjE1MjExMTQyODksImV4cCI6MTUyMzE4Nzg4OSwiZGF0YSI6W119.w9XptKx1EzXGqswE2x5L3PA240xYelf8gqx94PUlkpE",
  "token_type": "Bearer"
}
```

En las solicitudes siguientes debe enviar el `access_token` en el encabezado `Authorization: Bearer`. Para simplificar, si desea usar este documento como ejemplo o para pruebas, exportaremos el token de acceso
a la variable de entorno `TOKEN`. Así, todos los ejemplos con curl de este documento usarán ese nombre corto en lugar de la cadena larga del token:

```
export TOKEN=eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpYXQiOjE1MjExMTQyODksImV4cCI6MTUyMTIwMDY4OSwiZGF0YSI6eyJuYW1lIjoiYWRtaW4ifX0.5cF825r08UHsaw9odM3up9l4oiEZF7ufGaa6xjZl9H4
```

El token de acceso expira después de cierto tiempo; cuando ocurra, recibirá una respuesta con estado `expired`. Entonces puede usar
el token de renovación (`refresh_token`) para obtener un token de acceso nuevo sin volver a escribir usuario y contraseña. La ruta
para renovar el token de acceso es */pbxapi/authenticate/renewtoken?refresh_token={refresh_token}&access_token={expired_access_token}*

***

<a name='extensions'></a>
### Extensiones

Este recurso permite acceder a las extensiones de su sistema Tlania PBX.

<a name='extensions_retrieve_all'></a>
#### CONSULTAR TODAS LAS EXTENSIONES

Envíe una solicitud GET a _/pbxapi/extensions_

*Ejemplo*

>curl -s -k -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions | python -m json.tool

*Respuesta:*

```json
{
    "results": [
    {
            "dial": "SIP/1000",
            "extension": "1000",
            "name": "Antonio",
            "secret": "6bs0sPut0079",
            "tech": "sip"

    },
    {
            "dial": "SIP/1001",
            "extension": "1001",
            "name": "Jose",
            "secret": "Issab3l2018",
            "tech": "sip"

    },
    {
            "dial": "SIP/1002",
            "extension": "1002",
            "name": "Maria Granuja",
            "secret": "eec8ef4d15658f6b167910404d3cbdb0",
            "tech": "sip"

    },
    {
            "dial": "SIP/1003",
            "extension": "1003",
            "name": "Pedro Picapiedras",
            "secret": "05c7b12a812d3c1ee6df50794c512451",
            "tech": "sip"

    }
        ]

}
```

<a name='extensions_retrieve_one'></a>
#### CONSULTAR UNA EXTENSIÓN

Envíe una solicitud GET a _/pbxapi/extensions/id_, donde `id` es el número de extensión.

*Ejemplo*

>curl -k -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions/1002 | python -m json.tool

*Respuesta*

```json
{
    "results": [
    {
            "dial": "SIP/1002",
            "extension": "1002",
            "name": "Maria Granuja",
            "secret": "eec8ef4d15658f6b167910404d3cbdb0",
            "tech": "sip"

    }

        ]

}
```
<a name='extensions_insert'></a>
#### CREAR UNA EXTENSIÓN NUEVA (sin indicar el número de extensión)

Envíe una solicitud POST a _/pbxapi/extensions_

Cada vez que cree una extensión nueva, la PBX aplicará los cambios de configuración automáticamente. Si desea evitarlo (por ejemplo, porque va a hacer varias llamadas seguidas), envíe la variable `reload` con valor 0 o false.

Algunas variables que puede usar:

* name: nombre del usuario o de la extensión
* ringtimer: segundos que timbra la extensión
* voicemail: [ novm | default ]
* recording_in_internal: [ always | dontcare | never ]
* recording_in_external: [ always | dontcare | never  ]
* recording_out_internal: [ always | dontcare | never  ]
* recording_out_external: [ always | dontcare | never  ]

Las variables deben enviarse en formato JSON, con el encabezado `application/json`.

*Ejemplo*

>curl -v -k -X POST -d '{"name":"Some Name","voicemail":"novm","ringtimer":"30"}' -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions

*Resultado*

Estado HTTP:   HTTP/1.1 201 Created  
Encabezado HTTP Location: https://localhost/pbxapi/extensions/{extension}  
(donde {extension} es el siguiente número de extensión disponible, elegido automáticamente por el sistema)  

*Respuesta*

No hay cuerpo de respuesta.

##### Aplicar cambios

Cada vez que cree, actualice o elimine una extensión, la PBX aplicará los cambios de configuración automáticamente. Si desea evitarlo (por ejemplo, porque va a hacer varias llamadas seguidas), envíe la variable `reload` con valor 0 o false.


<a name='extensions_insertspecify'></a>
#### CREAR UNA EXTENSIÓN NUEVA (indicando el número de extensión)

Envíe una solicitud PUT a _/pbxapi/extensions/{extension}_ con las mismas variables que POST. Si {extension} ya existe, se actualizan sus datos. Recuerde que las variables deben enviarse en formato JSON en el cuerpo de la solicitud.


*Ejemplo*

>curl -v -k -X PUT -d '{"name":"Daniel","secret":"unaclave"}'  -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions/1005

*Resultado*

Estado HTTP: HTTP/1.1 200 OK  
Encabezado HTTP Location: https://localhost/pbxapi/extensions/{extension}  
Location solo se envía si el recurso se creó en lugar de actualizarse.  

*Respuesta*

No hay cuerpo de respuesta.

<a name='extensions_update'></a>
#### ACTUALIZAR UNA EXTENSIÓN

Envíe una solicitud PUT a _/pbxapi/extensions/{extension}_ con las variables que desea actualizar, donde {extension} ya existe en el sistema; de lo contrario, se crea una nueva.

*Ejemplo*

>curl -v -k -X PUT -d '{"secret":"unaclave"}'  -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions/1005

*Resultado*

Estado HTTP: HTTP/1.1 200 OK

*Respuesta*

No hay cuerpo de respuesta.


<a name='extensions_delete'></a>
#### ELIMINAR UNA EXTENSIÓN

Envíe una solicitud DELETE a */pbxapi/extensions/{extension},[{more},{extensions}]*

Puede indicar una extensión o varias separadas por comas.

*Ejemplo*

Eliminar la extensión 1005:

>curl -v -L -k -X DELETE -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions/1005


Eliminar las extensiones 1005 y 1006:

>curl -v -L -k -X DELETE -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions/1005,1006

*Resultado*

Estado HTTP: HTTP/1.1 200 OK

*Respuesta*

No hay cuerpo de respuesta.

***

<a name='ringgroups'></a>
### Grupos de timbrado

Este recurso permite acceder a los grupos de timbrado de su sistema Tlania PBX:


<a name='ringgroups_retrieve_all'></a>
#### CONSULTAR TODOS LOS GRUPOS DE TIMBRADO

Envíe una solicitud GET a /pbxapi/ringgroups

*Ejemplo*

>curl -s -k -H "Authorization: Bearer $TOKEN://localhost/pbxapi/ringgroups | python -m json.tool

*Respuesta:*
```json
{
    "results": [
        {
            "change_callerid": "default",
            "destination": "from-internal,600,1",
            "extension": "600",
            "extension_list": [
                "200",
                "201"
            ],
            "fixed_callerid": "",
            "id": "600",
            "name": "Sales",
            "strategy": "ringall"
        }
    ]
}
```

<a name='ringgroups_retrieve_one'></a>
#### CONSULTAR UN GRUPO DE TIMBRADO CON TODOS SUS CAMPOS

Algunas entidades tienen muchos campos de configuración. Para simplificar, las vistas predeterminadas muestran solo los campos principales de cada entidad. Si desea ver todos los campos disponibles, agregue `fields=*` al final de la URI, o bien indique una lista de campos específicos separados por comas. Este es un ejemplo para consultar un grupo de timbrado con todos sus campos:

>curl -s -k -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/ringgroups/600?fields=* | python -m json.tool

*Respuesta:*
```json
{
    "results": [
        {
            "alert_info": "",
            "announce_id": 0,
            "change_callerid": "default",
            "cid_name_prefix": "",
            "confirm_calls": "off",
            "destination": "from-internal,600,1",
            "destination_if_no_answer": "app-blackhole,hangup,1",
            "enable_call_pickup": "off",
            "extension": "600",
            "extension_list": [
                "200",
                "201"
            ],
            "fixed_callerid": "",
            "id": "600",
            "ignore_call_forward_settings": "off",
            "music_on_hold_ringing": "Ring",
            "name": "Sales",
            "recording": "dontcare",
            "remote_announce_id": 0,
            "ring_time": 20,
            "skip_busy_agent": "off",
            "strategy": "ringall",
            "too_late_announce_id": 0
        }
    ]
}
```

<a name='ringgroups_insert'></a>
#### CREAR UN GRUPO DE TIMBRADO NUEVO (sin indicar el número de extensión)

Envíe una solicitud POST a _/pbxapi/ringgroups_

*Campos obligatorios*: al crear un grupo de timbrado nuevo es obligatorio enviar `extension_list` en el cuerpo JSON.

Cada vez que cree un grupo de timbrado nuevo, la PBX aplicará los cambios de configuración automáticamente. Si desea evitarlo (por ejemplo, porque va a hacer varias llamadas seguidas), envíe la variable `reload` con valor 0 o false.

Algunas variables que puede usar:

* name: nombre del grupo de timbrado
* strategy: estrategia de timbrado que se usará: [ ringall | ringall-prim | hunt | hunt-prim | memoryhunt | memoryhunt-prim | firstavailable | firstnotonphone ]
* ring_time: segundos que timbra el grupo (máximo 300 segundos)
* extension_list: arreglo con la lista de números de extensión

Las variables deben enviarse en formato JSON, con el encabezado `application/json`.

*Ejemplo*

>curl -v -k -X POST -d '{"name":"Sales","strategy":"ringall","ring_time":"120","extension_list":["200","201"]}' -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/extensions

*Resultado*

Estado HTTP:   HTTP/1.1 201 Created  
Encabezado HTTP Location: https://localhost/pbxapi/ringgroups/{extension}  
(donde {extension} es el siguiente número de extensión disponible, elegido automáticamente por el sistema)  

*Respuesta*

No hay cuerpo de respuesta.

<a name='ringgroups_insertspecify'></a>
#### CREAR UN GRUPO DE TIMBRADO NUEVO (indicando el número de extensión)

Envíe una solicitud PUT a _/pbxapi/ringgroups/{extension}_ con las mismas variables que POST. Si {extension} ya existe, se actualizan sus datos. Recuerde que las variables deben enviarse en formato JSON en el cuerpo de la solicitud.


*Ejemplo*

>curl -v -k -X PUT -d '{"name":"Sales","strategy":"ringall","extension_list":["200","201"]}'  -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/ringgrouops/600

*Resultado*

Estado HTTP: HTTP/1.1 200 OK  
Encabezado HTTP Location: https://localhost/pbxapi/ringgroups/{extension}  
Location solo se envía si el recurso se creó en lugar de actualizarse.  

*Respuesta*

No hay cuerpo de respuesta.


<a name='ringgroups_update'></a>
#### ACTUALIZAR UN GRUPO DE TIMBRADO

Envíe una solicitud PUT a _/pbxapi/ringgroups/{extension}_ con las variables que desea actualizar, donde {extension} ya existe en el sistema; de lo contrario, se crea uno nuevo. El ejemplo siguiente cambia el nombre del grupo de timbrado 600 a "NewName":

*Ejemplo*

>curl -v -k -X PUT -d '{"name":"NewName"}'  -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/ringgroups/600

*Resultado*

Estado HTTP: HTTP/1.1 200 OK

*Respuesta*

No hay cuerpo de respuesta.


<a name='ringgroups_delete'></a>
#### ELIMINAR UN GRUPO DE TIMBRADO

Envíe una solicitud DELETE a */pbxapi/ringgroups/{extension},[{more},{extensions}]*

Puede indicar una o varias extensiones de grupos de timbrado separadas por comas.

*Ejemplo*

Eliminar el grupo de timbrado 600:

>curl -v -L -k -X DELETE -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/ringgroups/600


Eliminar los grupos de timbrado 600 y 610:

>curl -v -L -k -X DELETE -H "Authorization: Bearer $TOKEN" https://localhost/pbxapi/ringgroups/600,610

*Resultado*

Estado HTTP: HTTP/1.1 200 OK

*Respuesta*

No hay cuerpo de respuesta.


