/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: expand/collapse buttons use the jQuery UI 1.14 button API; checkboxes stay native
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
$(document).ready(function() {
    // Acción para el botón de expandir y colapsar
    // jQuery UI 1.14 solo lee las opciones antiguas "icons"/"text" con $.uiBackCompat: se usa "icon"/"showLabel"
    $('button.resource-branch-manip').button({
        icon: 'ui-icon-minusthick',
        showLabel: false
    }).on('click', function(event) {
        event.preventDefault();
        var tr_button = $(this).parents('tr').first();
        if ($(this).children('span').hasClass('ui-icon-minusthick')) {
            collapseChildren(tr_button);
        } else {
            expandChildren(tr_button);
        }
    });

    // Las casillas de acceso y de privilegios se dejan nativas, con el estilo de las demás casillas del tema
    $('input[type=checkbox][name="resource_access[]"]').on('click', function(event) {
        // Actualizar la cuenta de módulos activos
        var curmodule_id = $(this).parent('td').parent('tr').find('input[name=id]').val();
        var parentmodule_id;
        do {
            parentmodule_id = $('input[name=id][value='+curmodule_id+']').parent('td').parent('tr').find('input[name=idparent]').val();
            if (parentmodule_id != undefined) curmodule_id = parentmodule_id;
        } while (parentmodule_id != undefined);

        updateEnabledCount(curmodule_id);
    });

    // Colapsar todos los niveles
    $('button.level-1').trigger('click');
});

function expandChildren(tr_button)
{
    var resource_id = tr_button.find('input[name=id]').val();
    $('input[name=idparent][value='+resource_id+']').parent('td').parent('tr').each(function () {
        $(this).show();
    });
    tr_button.find('button > span.ui-icon')
        .removeClass('ui-icon-plusthick')
        .addClass('ui-icon-minusthick');
}

function collapseChildren(tr_button)
{
    var resource_id = tr_button.find('input[name=id]').val();
    $('input[name=idparent][value='+resource_id+']').parent('td').parent('tr').each(function () {
        collapseChildren($(this));
        $(this).hide();
    });

    tr_button.find('button > span.ui-icon')
        .removeClass('ui-icon-minusthick')
        .addClass('ui-icon-plusthick');
}

function updateEnabledCount(curmodule_id)
{
    // Enumerar hijos, si existen
    var children_list = $('input[name=idparent][value='+curmodule_id+']')
        .parent('td').parent('tr');
    if (children_list.length > 0) {
        var children_count = 0;
        children_list.each(function() {
            children_count += updateEnabledCount($(this).find('input[name=id]').val());
        });
        var spancount = $('input[name=id][value='+curmodule_id+']').parent('td').parent('tr')
            .find('span.enabledcount');
        if (children_count > 0)
            spancount.css('font-weight', 'bold');
        else
            spancount.css('font-weight', 'normal');
        spancount.text(children_count);
        return children_count;
    } else {
        return $('#resource-access-'+curmodule_id).is(':checked') ? 1 : 0;
    }
}
