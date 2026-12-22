/**
 * Graduate Lookup Visitors (resources/views/admin/hcd/graduate_visitors.blade.php):
 * the visitor log, paged on the server (GraduateVisitorController@data).
 */
$(function () {
    var $table = $('#graduate_visitors_table');

    var table = window.initServerTable('#graduate_visitors_table', {
        ajaxUrl: $table.data('url'),
        // A log of people's details, viewed here only — like the Audit Logs.
        print: false,
        order: [[0, 'desc']],
        extraData: function () {
            return { status_filter: $('#visitorStatusFilter').val() || '' };
        },
        columns: [
            { orderable: true },
            { orderable: true },
            { orderable: true },
            { orderable: false },
            { orderable: true },
            { orderable: false }
        ]
    });

    // Same row as "Show N entries", after it.
    $('#graduate_visitors_table_wrapper .dt-toolbar-left').append($('#visitorStatusFilterWrap'));

    $('#visitorStatusFilter').on('change', function () {
        $(this).toggleClass('is-active', $(this).val() !== '');
        table.draw();
    });
});
