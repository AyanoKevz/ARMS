/**
 * Email Logs (resources/views/admin/email_logs.blade.php), both admin portals.
 *
 * The table is paged on the server (App\Support\EmailLogTable) through
 * table-component.js, which also runs the search box and the date filter;
 * this adds the Sent / Failed filter beside "Show N entries".
 */
$(function () {
    var $table = $('#email_logs_table');
    if (!$table.length) return;

    var table = window.initServerTable('#email_logs_table', {
        ajaxUrl: $table.data('url'),
        // Viewed here only, like the Audit Logs.
        print: false,
        order: [[0, 'desc']],
        extraData: function () {
            return { status_filter: $('#emailStatusFilter').val() || '' };
        },
        columns: [
            { orderable: true },
            { orderable: true },
            { orderable: true },
            { orderable: true },
            { orderable: true },
            { orderable: true }
        ]
    });

    // Same row as "Show N entries", after it.
    $('#email_logs_table_wrapper .dt-toolbar-left').append($('#emailStatusFilterWrap'));

    $('#emailStatusFilter').on('change', function () {
        $(this).toggleClass('is-active', $(this).val() !== '');
        table.draw();
    });
});
