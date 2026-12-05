{literal}
<script type='text/javascript'>
var themeName='elastixneo'; //nombre del tema
$(document).ready(function(){
    $("#togglebookmark").on('click', function() {
        var imgBookmark = $("#togglebookmark").attr('src');
        if(/bookmarkon.png/.test(imgBookmark)) {
            $("#togglebookmark").attr('src',"web/themes/"+themeName+"/images/bookmark.png");
        } else {
            $("#togglebookmark").attr('src',"web/themes/"+themeName+"/images/bookmarkon.png");
        }
    });



    $("#export_button").on('mouseenter',
      function () {
          $(this).addClass("exportBorder");
      }).on('mouseleave',
      function () {
          $(this).removeClass("exportBorder");
          $(this).attr("aria-expanded","false");
          $(this).removeClass("exportBackground");
          $(".letranodec").css("color","#444444");
          $("#subMenuExport").addClass("neo-display-none");
      }
    );
    $("#neo-table-button-download-right").on('click',
      function () {
          if($(this).attr("aria-expanded") == "false"){
          var exportPosition = $('#export_button').position();
          var top = exportPosition.top + 41;
          var left = exportPosition.left - 3;
          $("#subMenuExport").css('top',top+"px");
          $("#subMenuExport").css('left',left+"px");
          $(this).attr("aria-expanded","true");
          $(this).addClass("exportBackground");
          $(".letranodec").css("color","#FFFFFF");
          $("#subMenuExport").removeClass("neo-display-none");
          }
          else{
          $(".letranodec").css("color","#444444");
          $("#subMenuExport").addClass("neo-display-none");
          $(this).removeClass("exportBackground");
          $(this).attr("aria-expanded","false");
          }
      }
    );

    $("#subMenuExport").on('mouseenter',
      function () {
        $(this).removeClass("neo-display-none");
        $(".letranodec").css("color","#FFFFFF");
        $("#export_button").attr("aria-expanded","true");
        $("#export_button").addClass("exportBackground");
      }).on('mouseleave',
      function () {
        $(this).addClass("neo-display-none");
        $(".letranodec").css("color","#444444");
        $("#export_button").removeClass("exportBackground");
        $("#export_button").attr("aria-expanded","false");
      }
    );

   $('#header_open_sidebar, a.chat-close').on('click', function (e) {
      $('div.page-container').toggleClass('chat-visible');
      toggle_sidebar_menu(true);
      e.stopPropagation();
   });

});

function removeNeoDisplayOnMouseOut(ref){
    $(ref).find('div').addClass('neo-display-none');
}

function removeNeoDisplayOnMouseOver(ref){
    $(ref).find('div').removeClass('neo-display-none');
}
</script>
{/literal}

<input type="hidden" id="userMenuColor" value="{$MENU_COLOR}" />
<input type="hidden" id="toolTip_addBookmark" value="{$ADD_BOOKMARK}" />
<input type="hidden" id="toolTip_removeBookmark" value="{$REMOVE_BOOKMARK}" />
<input type="hidden" id="toolTip_addingBookmark" value="{$ADDING_BOOKMARK}" />
<input type="hidden" id="toolTip_removingBookmark" value="{$REMOVING_BOOKMARK}" />
<input type="hidden" id="toolTip_hideTab" value="{$HIDE_IZQTAB}" />
<input type="hidden" id="toolTip_showTab" value="{$SHOW_IZQTAB}" />
<input type="hidden" id="toolTip_hidingTab" value="{$HIDING_IZQTAB}" />
<input type="hidden" id="toolTip_showingTab" value="{$SHOWING_IZQTAB}" />
<input type="hidden" id="amount_char_label" value="{$AMOUNT_CHARACTERS}" />
<input type="hidden" id="save_note_label" value="{$MSG_SAVE_NOTE}" />
<input type="hidden" id="get_note_label" value="{$MSG_GET_NOTE}" />
<input type="hidden" id="tlania_theme_name" value="{$THEMENAME}" />
<input type="hidden" id="lbl_no_description" value="{$LBL_NO_STICKY}" />

<!-- inicio del menú tipo acordeon-->
<div class="sidebar-menu">
    <header class="logo-env">
        <!-- logotipo -->
        <div class="logo">
            <a href="index.php?menu=dashboard" class="tl-brand" aria-label="TLANIA - Inicio">
                <img class="tl-brand__mark" src="{$WEBPATH}themes/{$THEMENAME}/images/tania/tania-mark.webp" width="40" height="40" alt="" />
                <span class="tl-brand__text">
                    <img class="tl-brand__wordmark" src="{$WEBPATH}themes/{$THEMENAME}/images/tania/tania-wordmark.webp" width="150" height="40" alt="TLANIA" />
                    <span class="tl-brand__tag">Mesofuturismo digital</span>
                </span>
            </a>
        </div>
        <!-- icono de colapso del logotipo -->
        <div class="sidebar-collapse">
            <a href="#" class="sidebar-collapse-icon without-animation"><!-- agregue la clase "with-animation" si quiere animar la barra lateral al expandirse o colapsarse -->
                <i class="entypo-menu"></i>
            </a>
        </div>
        <!-- icono para abrir y cerrar el menú (no se debe quitar si se quiere habilitar el menú en dispositivos móviles) -->
        <div class="sidebar-mobile-menu visible-xs">
            <a href="#" class="without-animation"><!-- agregue la clase "with-animation" para admitir la animación -->
                <i class="entypo-menu"></i>
            </a>
        </div>
    </header>

    <ul id="main-menu" class="">
        <!-- agregue la clase "multiple-expanded" para permitir abrir varios submenús a la vez -->
        <!-- la clase "auto-inherit-active-class" agrega automáticamente la clase "active" a los elementos padre que ya la tienen -->
        <!-- Barra de búsqueda -->
        <li id="search">
            <form method="get" action="">
                <input type="text" id="search_module_tlania" name="search_module_tlania" class="search-input" placeholder="{$MODULES_SEARCH}"/>
                <button type="submit">
                    <i class="entypo-search"></i>
                </button>
            </form>
        </li>
        <!--recorremos el arreglo del menu nivel primario-->
        {foreach from=$arrMainMenu key=idMenu item=menu name=menuMain}
            {if $idMenu eq $idMainMenuSelected}
                <li class="active opened active">
            {else}
                <li>
            {/if}
                    <a href="index.php?menu={$idMenu}">
                         <i class="{$menu.icon} tl-ico" data-tl-icon="{$idMenu}"></i>
			<!--<span>{$idMenu}</span>-->
			<span>{$menu.Name}</span>
                    </a>
                    <ul>
                        <!--recorremos el arreglo del menu nivel secundario-->
                        {foreach from=$menu.children key=idSubMenu item=subMenu}
                            {if $idSubMenu eq $idSubMenuSelected}
                                <li class="active opened active">
                            {else}
                                <li>
                            {/if}
                            {if $subMenu.Type eq "popup"}
                                <a href="{$subMenu.Link}" target="{$idSubMenu}">
                                    <span>{$subMenu.Name}</span>
                                </a>
                            {else}
                                <a href="index.php?menu={$idSubMenu}">
                                    <span>{$subMenu.Name}</span>
                                </a>
                            {/if}
                            {if $subMenu.children}
                                <ul>
                                    <!--recorremos el arreglo del menu de tercer nivel-->
                                    {foreach from=$subMenu.children key=idSubMenu2 item=subMenu2}
                                        <li>
                                            {if $subMenu2.Type eq "popup"}
                                                <a href="{$subMenu2.Link}" target="{$idSubMenu2}">
                                                    <span>{$subMenu2.Name}</span>
                                                </a>
                                            {else}
                                                <a href="index.php?menu={$idSubMenu2}">
                                                    <span>{$subMenu2.Name}</span>
                                                </a>
                                            {/if}
                                        </li>
                                    {/foreach}
                                </ul>
                            {/if}
                        </li>
                        {/foreach}
                    </ul>
                </li>
        {/foreach}

        {$SHORTCUT}

    </ul>
</div>
<!-- fin del menú tipo acordeon-->

<!-- inicio del head principal-->
<div class="main-content">
<div class="tl-topbar">
    <!-- Información del perfil y notificaciones -->
    <span class="tl-topbar__user clearfix">
        <ul class="user-info pull-none-xsm">
            <!-- Información del perfil -->
            <li class="profile-info dropdown pull-right"><!-- agregue la clase "pull-right" si quiere colocarlo a la derecha -->
                <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                    <img  style="border:0px" src="index.php?menu=address_book&type=internal&action=getImage&idPhoto={$EXTENSION}&rawmode=yes&thumbnail=yes" alt="" class="img-circle" width="44" />
                    {$USER_LOGIN}
                </a>
                <!-- Flecha invertida -->
                <i style='font-size:15px;font-weight:bold;' class="fa fa-angle-down"></i>
                <!-- Subenlaces del perfil -->
                <ul class="dropdown-menu">

                    <!-- Flecha invertida -->
                    <li class="caret"></li>

                    <!-- Subenlaces del perfil -->
                    <li class="dropdown">
                        <a href="#" class="setadminpassword">
                            <i class="fa fa-user"></i>
                            {$CHANGE_PASSWORD}
                        </a>
                    </li>
                    <li class="dropdown">
                        <a {*data-toggle="dropdown"*} href="index.php?logout=yes" {*style="background-color: red"*}>
                            <i class="fa fa-sign-out"></i>
                            {$LOGOUT}
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
    </span>

    <!-- Enlaces directos -->
    <span class="tl-topbar__actions">
        <ul class="list-inline links-list pull-right neo-topbar-notification">

        <li class="tl-topbar__toggle">
            <a href="#" class="tl-theme-toggle" aria-label="Cambiar tema claro u oscuro" title="Tema claro / oscuro">
                <i class="fa fa-adjust" aria-hidden="true"></i>
            </a>
        </li>

        <li id="header_registration_info" class="profile-info dropdown">
            <a data-toggle="dropdown" class="" href="#">
                <i class="fa fa-info-circle"></i>
            </a>
            <ul class="dropdown-menu">

                <!-- Flecha invertida -->
                <li class="caret"></li>

                <!-- Subenlaces del perfil -->
                <li><a href="#" id="viewDetailsRPMs"><i class="fa fa-cube"></i>{$VersionDetails}</a></li>
                <li><a href="{$PRODUCT_URL}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i>{$TlaniaWebsite}</a></li>
                <li><a href="{$PRODUCT_DOCS_URL}" target="_blank" rel="noopener"><i class="fa fa-book"></i>{$DOCUMENTATION}</a></li>
                <li><a href="#" id="dialogabouttlania"><i class="fa fa-info-circle"></i>{$ABOUT_TLANIA2}</a></li>
            </ul>
        </li>

        <!--li id="header_notification_bar" class="dropdown">
            <a {*data-toggle="dropdown"*} class="" href="index.php?menu=addons">
                <i class="fa fa-cubes"></i>
            </a>
        </li-->

        <!-- inicio del menú desplegable de notificaciones-->
        <!--li id="header_notification_bar" class="dropdown">
            <a data-toggle="dropdown" class="" href="#">
                <i class="fa fa-heartbeat"></i>
            </a>
        </li-->
        <!-- fin del menú desplegable de notificaciones -->
        <li id="header_notification_bar" class="profile-info dropdown pull-right notifications" style="float: none !important;">
            <a data-toggle="dropdown" class="" href="#">
                <i id='notibell' class="fa fa-bell-o {$ANIMATE_NOTIFICATION}"></i>
            </a>
            <ul class="dropdown-menu">

                <!-- Flecha invertida -->
                <li class="caret"></li>

                        <li><p>{$NOTIFICATIONS.LBL_NOTIFICATION_SYSTEM}</p></li>
                <li>
                    <ul>
                        {foreach from=$NOTIFICATIONS.NOTIFICATIONS_PUBLIC item=NOTI}
                            <li id='notiitem{$NOTI.id}' class="{if $NOTI.level == "info"}notification-info{elseif $NOTI.level == "warning"}notification-warning{elseif $NOTI.level == "error"}notification-danger{/if}">
                                <a href="#" onclick='readNoti("{$NOTI.id}")'><i class="{if $NOTI.level == "info"}fa fa-info{elseif $NOTI.level == "warning"}fa fa-warning{elseif $NOTI.level == "error"}fa fa-ban{/if}"></i>{$NOTI.content}</a>
                            </li>
                        {foreachelse}
                            <li><p>{$NOTIFICATIONS.TXT_NO_NOTIFICATIONS}</p></li>
                        {/foreach}
                    </ul>
                </li>
                        <li><p>{$NOTIFICATIONS.LBL_NOTIFICATION_USER}</p></li>
                <li>
                    <ul>
                        {foreach from=$NOTIFICATIONS.NOTIFICATIONS_PRIVATE item=NOTI}
                            <li class="{if $NOTI.level == "info"}notification-info{elseif $NOTI.level == "warning"}notification-warning{elseif $NOTI.level == "error"}notification-danger{/if}">
                                <a href="#"><i class="{if $NOTI.level == "info"}fa fa-info{elseif $NOTI.level == "warning"}fa fa-warning{elseif $NOTI.level == "error"}fa fa-ban{/if}"></i>{$NOTI.content}</a>
                            </li>
                        {foreachelse}
                            <li><p>{$NOTIFICATIONS.TXT_NO_NOTIFICATIONS}</p></li>
                        {/foreach}
                    </ul>
                </li>
            </ul>
        </li>
{if $TLANIA_PANELS}
        <!-- LISTA DE LA BARRA LATERAL -->
        <li id="header_open_sidebar">
            <a href="#" data-toggle="chat" data-collapse-sidebar="1"><i class="fa fa-th-list"></i></a>
        </li>
{/if}
        </ul>
    </span>


</div>
<div class="tl-friso" aria-hidden="true"></div>

				<!-- Ruta de navegación 3 -->
<ol class="breadcrumb bc-2">

    {foreach from=$BREADCRUMB item=value name=menu}
        {if $smarty.foreach.menu.first}
             <li>
                <a href="/"> <i class="entypo-home"></i></a>
                <a href="#"> {$value}</a>
             </li>
        {elseif $smarty.foreach.menu.last}
            <li class="active"><strong>{$value}</strong></li>
        {else}
            <li><a href="#">{$value}</a></li>
        {/if}
   {/foreach}
   <li id="tenant-help">
    <a class="" href="#" onclick="popUp('help/?id_nodo={if !empty($idSubMenu2Selected)}{$idSubMenu2Selected}&name_nodo={$nameSubMenu2Selected}{else}{$idSubMenuSelected}&name_nodo={$nameSubMenuSelected}{/if}','1000','460')"> 
        <i class="fa fa-support"></i>
    </a>
   </li>
   <li id="tenant-sticky" class="dropdown">
   	<a id="togglestickynote1" href="#">
   		<i class="fa fa-sticky-note"></i>
   	</a>
   </li>
</ol>

<!-- contenido del modulo-->
<div id="neo-contentbox">
    <div id="neo-contentbox-maincolumn">
        <input type="hidden" id="tlania_framework_module_id" value="{if empty($idSubMenu2Selected)}{$idSubMenuSelected}{else}{$idSubMenu2Selected}{/if}" />
        <input type="hidden" id="tlania_framework_webCommon" value="{$WEBCOMMON}" />
        <div class="neo-module-content">




