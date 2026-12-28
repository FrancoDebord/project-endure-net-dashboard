{{--
    Un graphique en barres et son tableau par question : chaque bras, puis les deux bras.
    Variables : $qcId (id DOM), $qcLabel (suivi), $qcSource (« Cohorte A · Form 7 »), $qcQuestions, $arms, $armColor
--}}
@php
    $qcCfg = [
        'label'     => $qcLabel,
        'source'    => $qcSource,
        'arms'      => collect($arms)->map(fn($a, $bk) => ['label' => $a['label'], 'color' => $armColor[$bk] ?? '#374151'])->all(),
        'questions' => collect($qcQuestions)->filter(fn($q) => array_sum($q['n']) > 0)->values(),
    ];
@endphp
@if ($qcCfg['questions']->isNotEmpty())
<div id="{{ $qcId }}">
    <div class="px-5 py-3 border-t border-gray-100 flex flex-wrap items-center gap-x-4 gap-y-2">
        <label class="text-xs text-gray-600">Aller à la question
            <select data-qc-nav class="ml-1 text-xs border border-gray-200 rounded-lg px-2 py-1.5"></select>
        </label>
        <p class="text-xs text-gray-500">« Copier le graphique » ou « Copier le tableau », puis Ctrl+V dans PowerPoint. L'image contient le titre, le bras et les effectifs.</p>
    </div>
    <div data-qc-list></div>
</div>
<script>QuestionCharts.mount(@json($qcId), @json($qcCfg));</script>
@endif
