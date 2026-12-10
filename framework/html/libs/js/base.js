function changeMenu()
{
	if ($('#miniMenu').is(':visible')) {
		// Cambiar de mini a menú completo
		$('#miniMenu').hide();
		$('#fullMenu').show();
		$('#tdMenuIzq').show();
	} else {
		// Cambiar de menú completo a mini
		$('#fullMenu').hide();
		$('#tdMenuIzq').hide();
		$('#miniMenu').show();
	}
}

    function openWindow(path) { popUp(path, 700, 460); }

    // Función de compatibilidad
    function confirmSubmit(message) { return confirm(message); }

    function popUp(path,width_value,height_value)
    {
        var features = 'width='+width_value+',height='+height_value+',resizable=no,scrollbars=yes,toolbar=no,location=no,menubar=no,status=no';
        var popupWin = window.open(path, "_cmdWin", features);
        popupWin.focus();
        //return true;
    }
    // End -->



var current_setTimeout = null;
function request(url,arrParams, recursive, callback)
{
    callback           = callback  || null;
    recursive          = recursive || null;

    /* Por Alex: muchos usuarios de la funcion request() crean un objeto de tipo
     * Array, y asignan propiedades para que sean usadas como parámetros en la
     * petición. Sin embargo, $.post() no acepta un Array, sino un objeto hash
     * ordinario. No se puede pasar el parámetro arrParams directamente a
     * $.post(), porque resulta en la ausencia de parámetros en la petición.
     * Por lo tanto, se tiene que iterar por las claves asignadas, y recolectar
     * el valor correspondiente en un hash ordinario. */
    var params = {};
    var empty_array = new Array();
    for (var k in arrParams) {
    	/* Por Alex: algunas bibliotecas Javascript (en particular Ember.js)
    	 * agregan mixin al Array, el cual a su vez agrega propiedades a todas
    	 * las instancias de Array. Estas propiedades deben ser excluidas de
    	 * las peticiones AJAX, o se presentan errores fatales de Javascript.
    	 * El filtro de abajo podría todavía fallar si la propiedad asignada
    	 * corresponde al mismo tipo de dato que una propiedad del mixin.
    	 * Para una propiedad que se asigna para request pero no está presente
    	 * en el mixin, typeof empty_array[k] debería evaluarse a "undefined".
    	 */
    	if (!(Array.prototype.isPrototypeOf(arrParams) && typeof arrParams[k] == typeof empty_array[k]))
    		params[k] = arrParams[k];
    }

    // Comienza petición por ajax
    $.post(url,
        params,
        function(dataResponse){
            var message        = dataResponse.message;
            var statusResponse = dataResponse.statusResponse;
            var error          = dataResponse.error;
            var stop_recursive = false;

			if(statusResponse == "ERROR_SESSION"){
				$.unblockUI();
				var r = confirm(error);
				if (r==true)
				  location.href = 'index.php';
				return;
			}

            if(callback)
                stop_recursive = callback(message,statusResponse,error);
            if(statusResponse){
                if(recursive & !stop_recursive){
                   current_setTimeout = setTimeout(function(){request(url,arrParams,recursive,callback)},2);
                   //la funcion espera 200ms para ejecutarse,pero la funcion actual si se termina de ejecutar,creando un hilo.
                }
            }
            else{
                //alert("hubo un problema de comunicacion...");
            }
        },
        'json');
    // Termina petición por ajax

}

function existsRequestRecursive()
{
    return (current_setTimeout)?true:false;
}

function clearResquestRecursive()
{
    clearTimeout(current_setTimeout);
}

function hide_message_error(){
    document.getElementById("message_error").style.display = 'none';
}

function ShowModalPopUP(title, width, height, html)
{
    $('.neo-modal-tlania-popup-content').html(html);
    $('.neo-modal-tlania-popup-title').text(title);

    var maskHeight = $(document).height();
    var maskWidth = $(window).width();

    $('.neo-modal-tlania-popup-blockmask').css({'width':maskWidth,'height':maskHeight});

    $('.neo-modal-tlania-popup-blockmask').fadeIn(600);
    $('.neo-modal-tlania-popup-blockmask').fadeTo("fast",0.8);

    var winH = $(window).height();
    var winW = $(window).width();

    var minpad = 10;
    var boxpadx = 25;
    var boxpady = 20;
    var vpad = (winH - height) / 2 - boxpady;
    var hpad = (winW - width) / 2 - boxpadx;
    if (vpad < minpad) vpad = minpad;
    if (hpad < minpad) hpad = minpad;
    $('.neo-modal-tlania-popup-content').css({
        'position':     'absolute',
        'top':          '40px',
        'bottom':       '20px',
        'left':         '20px',
        'right':        '20px'
    });
//    if (vpad == minpad || hpad == minpad) {
        $('.neo-modal-tlania-popup-content').css({
            'overflow-y':   'auto',
            'overflow-x':   'auto'
        });
/*    } else {
        $('.neo-modal-tlania-popup-content').css({
            'overflow-y':   'visible',
            'overflow-x':   'visible'
        });
    }
*/
    $('.neo-modal-tlania-popup-box').css({
        'height': winH - 2 * vpad - 2 * boxpady,
        'top': vpad,
        'width': winW - 2 * hpad - 2 * boxpadx,
        'left': hpad,
        'box-sizing': 'content-box' // para los temas de Tlania
        });
    $('.neo-modal-tlania-popup-box').fadeIn(2000);
    $('.neo-modal-tlania-popup-close').on('click', function() {
        hideModalPopUP();
    });
}

function hideModalPopUP()
{
    $('.neo-modal-tlania-popup-box').fadeOut(10);
    $('.neo-modal-tlania-popup-blockmask').fadeOut(20);
    $('.neo-modal-tlania-popup-content').html("");
}

function tlania_blockUI(msg)
{
	$.blockUI({
		message:	"<div style='margin: 10px;'><div align='center'><img src='images/loading2.gif' /></div><div align='center'><span style='font-size: 14px; '>"+msg+"</span></div></div>"
	});
}

$(document).ready(function(){
    //***Para los módulos con filtro se llama a la función pressKey
    if (document.getElementById("filter_value") ||
        document.getElementById("pageup") ||
        document.getElementById("neo-sticky-note-textarea")) {
        $('#pageup').on('keypress', keyPressed);
        $('#pagedown').on('keypress', keyPressed);
    }

    $('#viewDetailsRPMs').on('click', function() {
        $.get('index.php', {
            menu:       '_tlaniautils',
            action:     'dialogRPM',
            rawmode:    'yes'
        }, function(response) {
            var arrData = response.message;
            var statusResponse = response.statusResponse;
            var error = response.error;

            ShowModalPopUP(arrData['title'],380,800,arrData['html']);

            // La plantilla tiene una referencia a script que llama a versionRPM
        });
    });
    $('a.setadminpassword').on('click', function () {
        $.get('index.php', {
            menu:       '_tlaniautils',
            action:     'dialogPasswordTlania',
            rawmode:    'yes'
        }, function(response) {
            var arrData = response.message;
            var statusResponse = response.statusResponse;
            var error = response.error;

            ShowModalPopUP(arrData['title'], 380, 240, arrData['html']);

            // La plantilla tiene una referencia a script que llama a changePasswordTlania
       });
    });
    $('#dialogabouttlania').on('click', function() {
        $.get("index.php", {
            menu:       '_tlaniautils',
            action:     'showAboutUs',
            rawmode:    'yes'
        }, function(response) {
            var arrData = response.message;
            var statusResponse = response.statusResponse;
            var error = response.error;

            ShowModalPopUP(arrData['title'],450,330,arrData['html']);
        });
    });

    $('#search_module_tlania').autocomplete({
    	autoFocus:	true,
    	delay:		0,
    	minLength:	1,
    	source:		'index.php?menu=_tlaniautils&action=search_module&rawmode=yes',
    	focus:		function() { return false; },
    	select:		function(event, ui) { window.open('?menu='+ui.item.value, '_self'); },

    	// El div de búsqueda debe permanecer visible mientras se selecciona
    	open:		function(event, ui) { $(this).parents('div').first().css('display', 'block'); },
    	close:		function(event, ui) { $(this).parents('div').first().css('display', ''); }
    }).on('keydown', searchModuleKeys);

    var menu = getParameterByName("menu");
        if (typeof  menu!== "undefined" && menu) {
            var lblmenu = menu.split("_");

            if(lblmenu["0"]=="a2b") {
                $('#myframe').on('load', function() {
                    $(".topmenu-right-button a",myframe.document).attr("target","_self");
            });
        }
    }

    // En la clase paloSantoForm.class.php, a los input radio se definio
    // que tengan un estilo defaulf de jquery, para ello se declara una
    // clase global para que hereden todos los input radio el nuevo estilo.
    // jQuery UI 1.12 reemplazó buttonset() por controlgroup(); icon:false mantiene
    // los radios dibujados como botones, igual que el antiguo buttonset.
    $( ".radio_buttonset_elx" ).find( "input[type=radio]" ).checkboxradio({ icon: false });
    $( ".radio_buttonset_elx" ).controlgroup();

});

// Buscador de módulos (Ctrl K) solo con el teclado (T6-05). Con autoFocus la primera sugerencia ya
// está resaltada; si es la única (o la última), la flecha abajo de jQuery UI quita el resaltado y
// Enter enviaba el formulario de búsqueda en lugar de abrir el módulo. Se enlaza después del
// autocompletado, así que corre después de jQuery UI: las flechas dan la vuelta a la lista y Enter
// sin sugerencia resaltada abre la primera.
function searchModuleKeys(event)
{
    var ac = $(this).autocomplete('instance');
    if (!ac || !ac.menu.element.is(':visible') || ac.menu.active) return;
    var items = ac.menu.element.children('.ui-menu-item');
    if (!items.length) return;
    if (event.keyCode === 40) {
        ac.menu.focus(event, items.first());
    } else if (event.keyCode === 38) {
        ac.menu.focus(event, items.last());
    } else if (event.keyCode === 13) {
        event.preventDefault();
        ac.menu.focus(event, items.first());
        ac.menu.select(event);
    }
}

//Si se presiona enter se hace un submit al formulario para que se aplica el filtro
function keyPressed(e)
{
    var keycode;
    if (window.event) keycode = window.event.keyCode;
    else if (e) keycode = e.which;
    else return true;

	if (keycode == 13) {
		// Solo el formulario que contiene el campo (C-12): enviar todos hacía ganar a otro formulario
		var form = $(this).closest('form');
		(form.length ? form : $("form")).trigger('submit');
		return false;
	}
}

//Capturar el valor del parametro dado del url
function getParameterByName(name) {
    var match = RegExp('[?&]' + name + '=([^&]*)')
                    .exec(window.location.search);
    return match && decodeURIComponent(match[1].replace(/\+/g, ' '));

}

// Recoger el valor del módulo activo a partir de tlania_framework_module_id
function getCurrentTlaniaModule()
{
	return $('#tlania_framework_module_id').val();
}

//modificado por hgmnetwork.com para poder marcar y desmarcar todas las grabaciones , faxes y voicemail a la vez. o cualquier pagina que use checkbox

//modificado por hgmnetwork.com para poder marcar y desmarcar todas las grabaciones , faxes y voicemail a la vez. o cualquier pagina que use checkbox

function seleccionar_checkbox(activar){
if (activar===1){
// Seleccionar todos los checkboxes
$("input:checkbox").prop('checked', true);
};
if (activar===0){
// Deseleccionar todos los checkboxes
$("input:checkbox").prop('checked',false);
};
};
