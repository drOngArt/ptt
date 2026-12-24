<div class="wall-schedule">
  <div class="table-responsive">

    @php
      $firstDanceShown = false;

      $maxDances = !empty($compressedProgram)
        ? max(1, max(array_map(fn($r) => count($r->dances), $compressedProgram)))
        : 3;

      $programItems = collect($compressedProgram)->groupBy('noPrg');
    @endphp

    <table class="table mb-0 wall-schedule-table">

      @foreach($programItems as $lp => $items)

        <tbody class="wall-program-point {{ $loop->odd ? 'point-odd' : 'point-even' }}">

          @foreach($items as $programRound)

            @php
              $desc = $programRound->alternative_description
                ?: $programRound->description;
            @endphp

            <tr>

              {{-- Jeden numer Lp. dla całego punktu --}}
              @if($loop->first)
                <td class="wall-schedule-lp" rowspan="{{ count($items) }}">
                  @if($programRound->isDance)
                    <span class="lp-ball">
                      <span>{{ $lp }}</span>
                    </span>
                  @endif
                </td>
              @endif

              @if($programRound->isDance)

                {{-- Opis kategorii --}}
                <td class="wall-schedule-desc">
                  <span class="desc-text">
                    {{ $desc }}
                  </span>
                </td>

                {{-- Tańce --}}
                @foreach($programRound->dances as $dance)
                  <td class="wall-schedule-dance">
                    @php
                      $isCurrent = $currentDanceId !== null
                          && (int) $dance['danceId'] === (int) $currentDanceId;
                    @endphp
                    @if($isCurrent)
                      <button class="btn-deep-orange badge" type="button">
                        {{ $dance['dance'] }}
                        @if(!empty($dance['order']))
                          <span class="badge badge-pill">
                            {{ $dance['order'] }}
                          </span>
                        @endif
                        <!--<span class="fa fa-spinner fa-pulse ms-1"></span>-->
                      </button>
                    @else
                      @if(!empty($dance['order']))
                        <button class="btn btn-indigo badge" type="button">
                          {{ $dance['dance'] }}
                          <span class="badge badge-pill">
                            {{ $dance['order'] }}
                          </span>
                        </button>
                      @else
                        <span class="class_next">
                          {{ $dance['dance'] }}
                        </span>
                      @endif
                    @endif
                  </td>
                @endforeach
                @for($i = count($programRound->dances); $i < $maxDances; $i++)
                  <td class="p-1">&nbsp;</td>
                @endfor
              @else
                {{-- Przerwy i pozycje nietaneczne --}}
                <td class="text-muted" colspan="{{ $maxDances + 1 }}">
                  {{ $desc }}
                </td>
              @endif
            </tr>
          @endforeach
        </tbody>
      @endforeach
    </table>
  </div>
</div>