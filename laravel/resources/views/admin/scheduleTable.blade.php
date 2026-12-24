<div class="row">
    @php
        $maxDances = !empty($compressedProgram)
            ? max(1, max(array_map(
                fn($r) => count($r->dances ?? []),
                $compressedProgram
            )))
            : 4;
        $remainingColumns = $maxDances + 1;
        // Obsługa starszych programów bez presentationId
        $legacyCurrentDanceId = null;
        if ($currentPresentationId === null) {
            $legacyCurrentDanceId = $program
                ->where('isDance', 1)
                ->where('closed', 0)
                ->first()?->id;
        }
    @endphp

    <div class="col-lg-12">
        {{-- Parametry wydruku --}}
        <div class="d-flex justify-content-between align-items-center">
            <span class="fs-6 ps-3 print-only-row ms-auto">
                Parametry
            </span>
            <span class="btn-blue-gray fs-6 p-1 print-only-row"
                  style="border-radius: 6px;">
                &nbsp;{{ sprintf('%02d', $layout->parameter1) }}"
                &nbsp;{{ intdiv($layout->durationRound, 60) }}:{{ sprintf('%02d', $layout->durationRound % 60) }}"
                &nbsp;{{ intdiv($layout->durationFinal, 60) }}:{{ sprintf('%02d', $layout->durationFinal % 60) }}"
                &nbsp;{{ sprintf('%02d', $layout->parameter2) }}"&nbsp;
            </span>
        </div>
        <div class="table-responsive base-rounds-wrapper mx-1 mt-1">
            <table class="table table-bordered table-hover align-middle schedule-program-table">
              <thead>
                  <tr class="font-14pt px-2">
                      <th class="schedule-lp">Lp.</th>
                      <th class="schedule-floor-cell">AB</th>
                      <th class="schedule-slot-cell"><i class="fa fa-refresh"></i></th>
                      <th>
                          <div class="alignleft">Runda</div>
                          <div class="alignright">&nbsp;[ Prezentacje <i class="fa fa-sign-out mx-1 d-print-none"> Awans</i> ]</div>
                      </th>
                      <th class="userTime ekran">Czas</th>
                      <th class="schedule-groups-cell">Gr.</th>
                      <th colspan="{{ $maxDances }}">Tańce</th>
                  </tr>
              </thead>
                <tbody class="schedule-print-point schedule-print-extra">
                    {{-- Rozpoczęcie turnieju --}}
                    <tr class="print-only-row">
                        <td class="text-center align-middle">
                            <i class="fa fa-clock-o fa-1x"></i>
                        </td>
                        <td colspan="2"></td>
                        <td class="py-2">
                            <div class="font-print-18pt alignleft">
                                Rozpoczęcie turnieju
                            </div>
                        </td>
                        <td class="userTime ps-1">
                            <div class="font-print-18pt text-center align-middle">
                                <span class="userTime3 font-print-18pt">
                                    {{ $layout->startTime }}
                                </span>
                            </div>
                        </td>
                        <td colspan="{{ $remainingColumns }}"></td>
                    </tr>

                    <tr class="schedule-print-gap" aria-hidden="true"><td colspan="{{ $maxDances + 6 }}"></td></tr>
                </tbody>

                    {{-- Punkty programu --}}
                    @foreach($programItems as $itemIndex => $item)

                        @php
                            $isGrouped = $item['executionGroup'] !== null;
                            $rowCount = count($item['rounds']);
                            $previousSlot = null;
                            $itemTime = $itemTimes[$itemIndex] ?? '';
                        @endphp

                        <tbody class="schedule-print-point {{ $loop->odd ? 'point-odd' : 'point-even' }}">
                        @foreach($item['rounds'] as $index => $programRound)

                            @php
                                $floor = $programRound->floor ?? 'AB';
                                $slot = $programRound->executionSlot ?? 1;

                                $newSlot = $previousSlot !== null
                                    && $previousSlot != $slot;

                                $previousSlot = $slot;

                                $hideDances = preg_match(
                                    '/Rozpoczęcie|Zakończenie|Przerwa|Rozdanie|Ogłoszenie|Start|Koniec/iu',
                                    $programRound->description
                                );
                            @endphp

                            <tr @class([
                                'schedule-grouped' => $isGrouped,
                                'schedule-point-last' => $loop->last,
                                'schedule-group-first' => $isGrouped && $loop->first,
                                'schedule-group-last' => $isGrouped && $loop->last,
                                'schedule-new-slot' => $isGrouped && $newSlot,
                            ])>
                                {{-- Wspólny numer LP --}}
                                @if($loop->first)
                                    <td rowspan="{{ $rowCount }}"
                                        class="btn-circle fs-5 schedule-lp align-middle">
                                        {{ $itemIndex + 1 }}.
                                    </td>
                                @endif
                                {{-- Parkiet --}}
                                <td class="schedule-floor-cell">
                                    @if($programRound->isDance && !$hideDances)
                                        @if($floor === 'A')
                                            <span class="program-floor program-floor-a">A</span>
                                        @elseif($floor === 'B')
                                            <span class="program-floor program-floor-b">B</span>
                                        @endif
                                    @endif
                                </td>
                                
                                {{-- Zestaw --}}
                                <td class="schedule-slot-cell">
                                    @if($isGrouped && $programRound->isDance && !$hideDances)
                                        <span class="program-slot">{{ $slot }}</span>
                                    @endif
                                </td>

                                {{-- Opis rundy --}}
                                <td @class([
                                    'py-2',
                                    'text-muted' => !$programRound->isDance,
                                    'schedule-description-b' => $floor === 'B',
                                ])>
                                    {{-- EKRAN --}}
                                    <div class="ekran alignleft">
                                        {{ $programRound->description }}
                                        @if(!empty($programRound->alternative_description))
                                            <description class="alternativeDescription">
                                                {{ $programRound->alternative_description }}
                                            </description>
                                        @endif
                                    </div>
                                   @if($programRound->isDance)
                                      <div class="ekran alignright" style="white-space: nowrap;">
                                        @if($programRound->couples > 0)
                                          <span class="badge badge-secondary p-2">
                                            &nbsp;{{ $programRound->couples }}&nbsp;
                                          </span>
                                    
                                          @if(!empty($programRound->votesRequired))
                                            <span class="d-print-none">
                                              <i class="fa fa-sign-out mx-1" style="color: #858796;"></i>
                                              <span class="badge p-2" style="background-color: #E85D15; color: #FFF;">
                                                &nbsp;{{ $programRound->votesRequired }}&nbsp;
                                              </span>
                                            </span>
                                          @endif
                                    
                                        @elseif($programRound->couples > -1000)
                                          <span class="p-1">
                                            [&nbsp;{{ -$programRound->couples }}&nbsp;]
                                          </span>
                                        @endif
                                      </div>
                                    @endif

                                    {{-- DRUKARKA --}}
                                    <div class="drukarka font-print-18pt alignleft">
                                        {{ $programRound->alternative_description
                                            ?: $programRound->description }}
                                    </div>

                                    @if($programRound->isDance)
                                        <div class="drukarka alignright font-arial">
                                            @if($programRound->couples > 0)
                                                <span class="badge badge-secondary p-1 fs-5">
                                                    &nbsp;{{ $programRound->couples }}&nbsp;
                                                </span>
                                            @elseif($programRound->couples > -1000)
                                                <span class="p-1 fs-5">
                                                    [&nbsp;{{ -$programRound->couples }}&nbsp;]
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                {{-- Wspólny czas punktu programu --}}
                                @if($loop->first)
                                    <td rowspan="{{ $rowCount }}"
                                        class="userTime ekran ps-1 schedule-time-cell">
                                        @if($itemTime !== '')
                                            <div class="font-14pt ekran text-center align-middle d-print-none">
                                                <span class="btn-blue-gray badge badge-pill">
                                                    {{ $itemTime }}
                                                </span>
                                            </div>
                                            <div class="font-print-18pt drukarka text-center align-middle">
                                                <span class="userTime3">
                                                    {{ $itemTime }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                @endif
                                @if(!$programRound->isDance || $hideDances)
                                    {{-- Przerwy i pozycje nietaneczne --}}
                                    <td colspan="{{ $remainingColumns }}"></td>
                                @else
                                    {{-- Liczba grup startowych --}}
                                    <td class="font-print-18pt text-center p-1 schedule-groups-cell">
                                        @if($programRound->groups != 1)
                                            {{ $programRound->groups }}
                                        @endif
                                    </td>
                                    {{-- Tańce --}}
                                    @foreach($programRound->dances as $dance)
                                        @php
                                            $dancePresentationId = $dance['presentationId'] ?? null;
                                            $isCurrent = !$dance['closed'] && (
                                                (
                                                    $currentPresentationId !== null &&
                                                    $dancePresentationId !== null &&
                                                    $dancePresentationId == $currentPresentationId
                                                ) ||
                                                (
                                                    $currentPresentationId === null &&
                                                    $legacyCurrentDanceId !== null &&
                                                    $dance['danceId'] == $legacyCurrentDanceId
                                                )
                                            );
                                        @endphp
                                        <td class="font-print-18pt text-center schedule-dance-cell">
                                            <tablecell>
                                                {{-- Kolejność sędziowania --}}
                                                @if(!empty($dance['order']))
                                                    <tc-order>
                                                        {{ $dance['order'] }}&nbsp;
                                                    </tc-order>
                                                @endif
                                                <tc-dance>
                                                    @if($dance['closed'])
                                                        <span class="dance-closed">
                                                            {{ $dance['dance'] }}
                                                        </span>
                                                    @elseif($isCurrent)
                                                        <div class="dance-current">
                                                            {{ $dance['dance'] }}
                                                        </div>
                                                    @else
                                                        {{ $dance['dance'] }}
                                                    @endif
                                                </tc-dance>
                                            </tablecell>
                                        </td>
                                    @endforeach

                                    {{-- Uzupełnienie brakujących komórek --}}
                                    @for($i = count($programRound->dances); $i < $maxDances; $i++)
                                        <td class="p-1 schedule-dance-cell">
                                            &nbsp;
                                        </td>
                                    @endfor
                                @endif
                            </tr>
                        @endforeach
                        <tr class="schedule-print-gap" aria-hidden="true"><td colspan="{{ $maxDances + 6 }}"></td></tr>
                        </tbody>
                    @endforeach

                    {{-- Ogłoszenie wyników --}}
                    @if($layout->parameter2 > 0 && !empty($endTime))
                        <tbody class="schedule-print-point schedule-print-extra">
                        <tr class="print-only-row">
                            <td class="text-center align-middle fs-5">
                                <i class="fa fa-star fa-1x"></i>
                            </td>
                            <td colspan="2"></td>
                            <td class="py-2">
                                <div class="font-print-18pt alignleft">
                                    Ogłoszenie wyników
                                </div>
                            </td>
                            <td class="userTime ps-1">
                                <div class="font-print-18pt text-center align-middle">
                                    <span class="userTime3 font-print-18pt">
                                        {{ \Carbon\Carbon::parse($endTime)
                                            ->subMinutes((int) $layout->parameter2)
                                            ->format('H:i') }}
                                    </span>
                                </div>
                            </td>
                            <td colspan="{{ $remainingColumns }}"></td>
                        </tr>
                        <tr class="schedule-print-gap" aria-hidden="true"><td colspan="{{ $maxDances + 6 }}"></td></tr>
                        </tbody>
                    @endif

                    {{-- Zakończenie turnieju --}}
                    <tbody class="schedule-print-point schedule-print-extra">
                    <tr class="print-only-row">
                        <td class="text-center align-middle">
                            <i class="fa fa-clock-o fa-1x"></i>
                        </td>
                        <td colspan="2"></td>
                        <td class="py-2">
                            <div class="font-print-18pt alignleft">
                                Zakończenie
                            </div>
                        </td>
                        <td class="userTime ps-1">
                            <div class="font-print-18pt text-center align-middle">
                                <span class="userTime3 font-print-18pt">
                                    {{ $endTime ?? '' }}
                                </span>
                            </div>
                        </td>
                        <td colspan="{{ $remainingColumns }}"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>