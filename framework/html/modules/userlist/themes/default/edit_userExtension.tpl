{*
  Tlania PBX
  https://github.com/tlaniapbx
  Based on Issabel 5

  Modified by Tlania: load the stylesheets of the tlania and tlania3 themes and the tlania3 dark mode in
  the popup, and wrap the form in the theme content container.
  Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>

  SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
  SPDX-License-Identifier: GPL-2.0-only
*}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
    "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html{if $THEMENAME eq 'tlania3'} data-tl-mode="dark"{/if}>
    <head>
        <title>Tlania</title>
        {* Mismas hojas de estilo y mismo modo (tlania3: contraste en negro) que la página principal del tema (MIE-002) *}
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/bootstrap.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-fonts.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-shell.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/font-awesome-animation.min.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-tokens.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-layout.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-components.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-legacy.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-modules.css">
        <link rel="stylesheet" href="{$path}themes/{$THEMENAME}/css/tlania-dark.css">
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
       con los tokens --tl-* para tablas, leyendas y botones en tlania y tlania3 (MIE-002) *}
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
