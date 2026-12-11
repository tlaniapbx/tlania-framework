{*
  Tlania PBX
  https://github.com/tlaniapbx
  Based on Issabel 5

  Modified by Tlania: lay the form out with the theme form classes (label above each field, themed fields and
  button) instead of a bare table.
  Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>

  SPDX-FileCopyrightText: Issabel Foundation and contributors
  SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
  SPDX-License-Identifier: GPL-2.0-or-later
*}
<link rel='stylesheet' href='modules/{$module_name}/themes/default/css/change_password.css' />
<script type='text/javascript' src="modules/{$module_name}/themes/default/js/change_password.js"></script>
<div class='tl-change-password'>
    <div class='form-group'>
        <label class='control-label' for='curr_pass'>{$CURRENT_PASSWORD}</label>
        <input type='password' class='form-control' id='curr_pass' name='curr_pass' value='' />
    </div>
    <div class='form-group'>
        <label class='control-label' for='curr_pass_new'>{$NEW_PASSWORD}</label>
        <input type='password' class='form-control' id='curr_pass_new' name='curr_pass_new' value='' />
    </div>
    <div class='form-group'>
        <label class='control-label' for='curr_pass_renew'>{$RETYPE_PASSWORD}</label>
        <input type='password' class='form-control' id='curr_pass_renew' name='curr_pass_renew' value='' />
    </div>
    <div class='tl-change-password__actions'>
        <input type='button' class='tl-btn' id='sendChanPass' name='sendChanPss' value='{$CHANGE_PASSWORD_BTN}' />
    </div>
</div>
<input type="hidden" id="lblCurrentPassAlert" value="{$CURRENT_PASSWORD_ALERT}" />
<input type="hidden" id="lblNewRetypePassAlert"   value="{$NEW_RETYPE_PASSWORD_ALERT}" />
<input type="hidden" id="lblPassNoTMatchAlert" value="{$PASSWORDS_NOT_MATCH}" />
