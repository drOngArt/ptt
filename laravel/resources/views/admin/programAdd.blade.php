
@extends('admin.master')

@section('title')
    Program dodany
@stop

@section('content')

@php
    $items = [];
    $groupIndexes = [];
    $maxDances = 0;

    // Łączymy oba programy na potrzeby widoku
    $allRounds = [];

    foreach ($program ?? [] as $round) {
        $allRounds[] = [
            'round' => $round,
            'added' => false,
        ];
    }

    foreach ($programAdd ?? [] as $round) {
        $allRounds[] = [
            'round' => $round,
            'added' => true,
        ];
    }

    // Grupowanie punktów programu
    foreach ($allRounds as $entry) {

        $round = $entry['round'];
        $group = $round->executionGroup ?? null;

        $maxDances = max(
            $maxDances,
            $round->isDance ? count($round->dances ?? []) : 0
        );

        if ($group !== null) {

            if (!isset($groupIndexes[$group])) {
                $groupIndexes[$group] = count($items);
                $items[] = [];
            }

            $items[$groupIndexes[$group]][] = $entry;

        } else {

            $items[] = [$entry];
        }
    }
@endphp

<style>
    #programAddTable {
        width: 100%;
    }

    #programAddTable td {
        vertical-align: middle;
    }

    #programAddTable .program-round {
        cursor: grab;
    }

    #programAddTable .program-lp {
        width: 40px;
        text-align: center;
        font-weight: bold;
    }

    #programAddTable .floor-column,
    #programAddTable .slot-column {
        width: 1%;
        text-align: center;
        white-space: nowrap;
    }

    #programAddTable .dance-column {
        width: 55px;
        text-align: center;
        white-space: nowrap;
    }

    #programAddTable .group-column {
        width: 45px;
        text-align: center;
    }

    #programAddTable .grouped > tr > td {
        background-color: #e8f0fc;
    }

    #programAddTable .added-round > td {
        color: IndianRed;
        background-color: Lavender;
    }

    #programAddTable .floor-b .round-description {
        padding-left: 28px;
    }

    #programAddTable .alternativeDescription {
        font-style: italic;
        color: #777;
    }

    #programAddTable .program-floor {
        display: inline-block;
        min-width: 24px;
        padding: 2px 5px;
        border: 1px solid #999;
        border-radius: 5px;
        font-weight: bold;
    }

    #programAddTable .program-slot {
        display: inline-block;
        min-width: 22px;
        font-weight: bold;
    }

    #programAddTable tc-dance,
    #programAddTable tc-order {
        display: block;
    }

    #programAddTable tc-order {
        color: #337ab7;
        font-weight: bold;
        min-height: 18px;
    }

    #programAddTable .sortable-placeholder {
        background-color: #d5e5fc;
        outline: 2px dashed #7b9ac4;
    }

    #programAddTable .dragging-row {
        opacity: 0.85;
    }
</style>

<div id="page-wrapper">

    {{ html()->form('POST', route('admin.program.final'))->open() }}
    @csrf

    <div class="row">
        <div class="col-lg-12">
            <h1 class="page-header">
                Aktualny program + dodane rundy

                <div class="pull-right">
                    {{ html()->submit('Zatwierdź')
                        ->class('btn btn-primary') }}
                </div>
            </h1>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-12">

            <p>
                Przeciągnij dodane rundy w odpowiednie miejsca programu.
                <span style="color: IndianRed;">
                    Dodane rundy oznaczono kolorem.
                </span>
            </p>

            <div class="table-responsive">

                <table id="programAddTable"
                       class="table table-bordered table-hover">

                    <thead>
                        <tr>
                            <th>Lp.</th>
                            <th>Parkiet</th>
                            <th>Zestaw</th>
                            <th>Runda</th>
                            <th>Gr.</th>

                            @if($maxDances > 0)
                                <th colspan="{{ $maxDances }}">
                                    Tańce
                                </th>
                            @endif
                        </tr>
                    </thead>

                    @foreach($items as $itemIndex => $item)

                        <tbody class="program-item
                            {{ count($item) > 1 ? 'grouped' : '' }}">

                            @foreach($item as $rowIndex => $entry)

                                @php
                                    $round = $entry['round'];
                                    $added = $entry['added'];

                                    $roundId = 'r'.$itemIndex.'_'.$rowIndex;

                                    $floor = $round->floor ?? 'AB';
                                    $group = $round->executionGroup ?? null;
                                    $slot = $round->executionSlot ?? 1;

                                    $dances = $round->isDance
                                        ? ($round->dances ?? [])
                                        : [];

                                    $groups = $added
                                        ? ''
                                        : ($round->groups ?? '');
                                @endphp

                                <tr class="program-round
                                    {{ $added ? 'added-round' : '' }}
                                    {{ $floor === 'B' ? 'floor-b' : '' }}">

                                    <td class="program-lp">
                                        @if($loop->first)
                                            {{ $itemIndex + 1 }}.
                                        @endif
                                    </td>

                                    <td class="floor-column">

                                        @if($floor !== 'AB')
                                            <span class="program-floor">
                                                {{ $floor }}
                                            </span>
                                        @endif

                                    </td>

                                    <td class="slot-column">

                                        @if($group !== null)
                                            <span class="program-slot">
                                                {{ $slot }}
                                            </span>
                                        @endif

                                    </td>

                                    <td class="round-description
                                        {{ !$round->isDance ? 'text-muted' : '' }}">

                                        <input type="hidden"
                                               name="roundId[]"
                                               value="{{ $roundId }}">

                                        <input type="hidden"
                                               name="roundName[]"
                                               value="{{ $round->description }}">

                                        <input type="hidden"
                                               name="isDance[]"
                                               value="{{ $round->isDance ? 1 : 0 }}">

                                        <input type="hidden"
                                               name="floor[]"
                                               value="{{ $floor }}">

                                        <input type="hidden"
                                               name="executionGroup[]"
                                               value="{{ $group }}">

                                        <input type="hidden"
                                               name="executionSlot[]"
                                               value="{{ $slot }}">

                                        <input type="hidden"
                                               name="roundAlternativeName[]"
                                               value="{{ $round->alternative_description ?? '' }}">

                                        <description class="description">
                                            {{ $round->description }}
                                        </description>

                                        @if(!empty($round->alternative_description))
                                            <div class="alternativeDescription">
                                                {{ $round->alternative_description }}
                                            </div>
                                        @endif

                                    </td>

                                    <td class="group-column">

                                        <input type="hidden"
                                               name="groupId[]"
                                               value="{{ $groups }}">

                                        @if($round->isDance)
                                            {{ $groups }}
                                        @endif

                                    </td>

                                    @foreach($dances as $d)

                                        @php
                                            $danceName = is_array($d)
                                                ? $d['dance']
                                                : $d;

                                            $closed = is_array($d)
                                                ? ($d['closed'] ?? false)
                                                : false;

                                            $order = is_array($d)
                                                ? ($d['order'] ?? '')
                                                : '';

                                            $danceKey = $roundId.$danceName;
                                        @endphp

                                        <td class="dance-column">

                                            <tablecell>

                                                <input type="hidden"
                                                       name="{{ $roundId }}DanceName[]"
                                                       value="{{ $danceName }}">

                                                <tc-dance>

                                                    <input type="checkbox"
                                                           class="danceCheckbox"
                                                           name="{{ $danceKey }}"
                                                           id="{{ $danceKey }}"
                                                           value="1"
                                                           @checked($closed)>

                                                    <label for="{{ $danceKey }}">
                                                        {{ $danceName }}
                                                    </label>

                                                </tc-dance>

                                                <tc-order>
                                                    {{ $order }}
                                                </tc-order>

                                                <input type="hidden"
                                                       name="order{{ $danceKey }}"
                                                       value="{{ $order }}">

                                            </tablecell>

                                        </td>

                                    @endforeach

                                    @if($maxDances > count($dances))
                                        <td colspan="{{ $maxDances - count($dances) }}">
                                        </td>
                                    @endif

                                </tr>

                            @endforeach

                        </tbody>

                    @endforeach

                </table>

            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-12">
            <div class="pull-right">
                {{ html()->submit('Zatwierdź')
                    ->class('btn btn-primary') }}
            </div>
        </div>
    </div>

    {{ html()->form()->close() }}

</div>

@stop

@section('customScripts')

<script>
    $(function () {

        const $table = $('#programAddTable');

        function refresh() {

            $table.children('tbody.program-item').each(function (i) {

                const $rows = $(this).children('tr.program-round');

                $rows.find('.program-lp').text('');

                $rows.first()
                    .find('.program-lp')
                    .text((i + 1) + '.');
            });
        }

        $table.sortable({

            items: '> tbody.program-item',

            axis: 'y',

            handle: '.program-round',

            cancel: 'input, button, label, select, textarea',

            distance: 8,

            placeholder: 'sortable-placeholder',

            forcePlaceholderSize: true,

            start: function (event, ui) {

                ui.item.addClass('dragging-row');
            },

            stop: function (event, ui) {

                ui.item.removeClass('dragging-row');

                refresh();
            }
        });

        refresh();
    });
</script>

@stop
