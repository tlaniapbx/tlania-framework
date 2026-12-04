{*
  Tlania PBX
  https://github.com/tlaniapbx
  Based on Issabel 5

  Modified by Tlania: load the theme stylesheets and the saved light/dark mode in the popup,
  and wrap the form in the theme content container.
  Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>

  SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
  SPDX-License-Identifier: GPL-2.0-only
*}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
    "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html data-tlania-theme="dark">
    <head>
        <title>Tlania</title>
        {* Mismo modo claro/oscuro y mismas hojas de estilo que la página principal del tema (MIE-002) *}
        <script>{literal}try{var t=localStorage.getItem('tlania-theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-tlania-theme',t);}}catch(e){}{/literal}</script>
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tania-fonts.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/bootstrap.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-shell.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/font-awesome-animation.min.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/styles.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/widgets.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/help.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/header.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/content.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/applet.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/table.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/rightbar.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tania-tokens.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tania.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tania-fx.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tania-nav.css">
        {$HEADER_LIBS_JQUERY}
        <script type="text/javascript" src="{$path}libs/js/base.js"></script>
        {$HEADER}
        {$HEADER_MODULES}
    </head>
    <body class="mainBody page-body">
    {if $THEMENAME eq "elastixneo"}
      <div>
        <div class="elxneo-module-title">
            <div class="name-left"></div>
            <span class="name">
          {if $icon ne null}
          <img src="{$icon}" width="22" height="22" align="absmiddle" />
          {/if}
          &nbsp;{$title}</span>
            <div class="name-right"></div>
          </div>
      <div id="elxneo-content">
{if !empty($mb_message)}
<div class="div_msg_errors" id="message_error">
    <div style="height:24px">
        <div class="div_msg_errors_title" style="padding-left:5px"><b style="color:red;">&nbsp;{$mb_title}</b></div>
        <div class="div_msg_errors_dismiss"><input type="button" onclick="hide_message_error();" value="{$md_message_title}"/></div>
    </div>
    <div style="padding:2px 10px 2px 10px">{$mb_message}</div>
</div>
{/if}
          {$CONTENT}
       </div>
    {else}
{if !empty($mb_message)}
    <table width="100%" cellspacing="0" cellpadding="0" border="0" align="center" class="message_board">
      <tbody id="table_error">
      <tr>
        <tr>
            <td valign="middle" class="mb_title">&nbsp;{$mb_title}</td>
        </tr>
        <tr>
            <td valign="middle" class="mb_message">{$mb_message}</td>
        </tr>
    </tbody></table>
{/if}
    {* Mismo contenedor que la página principal (main-content > neo-contentbox): ahí aplican las reglas del tema
       con los tokens --tl-* para tablas, leyendas y botones en modo claro y oscuro (MIE-002) *}
    <div class="main-content">
    <div id="neo-contentbox">
    <div id="neo-contentbox-maincolumn">
    <div class="neo-module-content">
    <div class="moduleTitle">
      &nbsp;&nbsp;<img src="{$icon}" border="0" align="absmiddle">&nbsp;&nbsp;{$title}
    </div>
    {$CONTENT}
    </div>
    </div>
    </div>
    </div>
{/if}
    </body>
</html>
