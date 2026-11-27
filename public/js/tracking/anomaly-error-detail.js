$(function () {
    var $app = $('#app');
    var projectId = $app.data('project-id');
    var message = $app.data('message');
    var source = $app.data('source');
    var line = $app.data('line');

    function renderTimeline(pontos) {
        var $chart = $('#timeline-chart').empty();
        if (!pontos || !pontos.length) {
            $chart.append('<div class="text-sm text-base-content/50">Sem dados no período.</div>');
            return;
        }

        var maxOcorrencias = Math.max.apply(null, pontos.map(function (p) { return parseInt(p.ocorrencias, 10) || 0; }).concat([1]));
        pontos.forEach(function (p) {
            var ocorrencias = parseInt(p.ocorrencias, 10) || 0;
            var altura = Math.max(4, Math.round((ocorrencias / maxOcorrencias) * 100));
            var dia = (p.dia || '').substring(0, 10);
            $chart.append('<div class="flex-1 bg-primary rounded-t" style="height:' + altura + '%" title="' + dia + ': ' + ocorrencias + '"></div>');
        });
    }

    $('#timeline-periodo').on('change', function () {
        $.post('/api/projetos/' + projectId + '/saude/erro/timeseries', {
            periodo: $(this).val(), message: message, source: source, line: line
        }, function (resp) {
            if (resp.status === 'success') { renderTimeline(resp.timeline); }
        }, 'json');
    });
});
