@extends('wall.master')

@section('title')
  Program Turnieju
@stop

@php
  $rounds     = is_array($rounds ?? null) ? $rounds : [];
  $danceNames = is_array($danceNames ?? null) ? $danceNames : [];
  $times      = is_array($times ?? null) ? $times : [];
  $couples    = is_array($couples ?? null) ? $couples : [];
  $couplesNo  = is_array($couplesNo ?? null) ? $couplesNo : [];
  $groupConst = is_array($groupConst ?? null) ? $groupConst : [];
  $programNumbers = [];

  $normalizeDescription = static function ($description) {
      $description = mb_strtoupper((string) $description, 'UTF-8');
      $description = str_replace('KOMBINACJA', 'KOMB.', $description);
      $description = preg_replace('/\bKOMB\.\s*/u', 'KOMB. ', $description);
  
      return trim(preg_replace('/\s+/u', ' ', $description));
  };  
  $programNumbers = [];
  
  foreach ($compressedProgram ?? [] as $programRound) {
      $key = $normalizeDescription($programRound->description);
      $programNumbers[$key] = $programRound->noPrg;
  }
  $programPointClasses = [];

  foreach (collect($compressedProgram ?? [])->groupBy('noPrg')->keys()->values() as $index => $lp) {
      $programPointClasses[$lp] = $index % 2 === 0
          ? 'point-odd'
          : 'point-even';
  }
  
  $lastProgramNo = null;
  $currentPointClass = '';

  $lastDescription = null;
@endphp

@section('content')
  @php
  $cs = (string) request()->input('colorSet', '3');
  $df = (string) request()->input('divideFactor', '40');
@endphp

    <div class="theme-{{ $cs }}" style="--wall-left: {{ is_numeric($df) ? $df.'%' : '36%' }};">
      <div class="wall-layout">
        <aside class="wall-left">
          <h1 class="mb-2">PROGRAM TURNIEJU</h1>
            <h3 class="mb-3">
            @if(!empty($times[0]))
              <i class="fa fa-clock-o me-1"></i> {{ $times[0] }}
            @endif
            @if(!empty($compressedProgram))
              <i class="fa fa-flag-checkered"></i> Koniec: ~ {{ $times[count($compressedProgram)+1] ?? '' }}
            @endif
          </h3>
            @include('wall.scheduleTable')
        </aside>

        <main class="wall-right">
        <div>

          @if(empty($rounds))
            <h3 class="w_page-header">...trwa przygotowanie danych turnieju ... :))</h3>
          @else
            @foreach($rounds as $pos => $round)
              @php
                $desc = $roundDescriptions[$pos] ?? null;
                $alt  = $roundAlternativeDescriptions[$pos] ?? '';
            
                $prgNo = $programNumbers[$normalizeDescription($desc)] ?? '';
                $newProgramPoint = $desc && (
                    $lastProgramNo === null ||
                    ($prgNo !== '' && $lastProgramNo !== $prgNo)
                );
                
                if ($newProgramPoint) {
                    $currentPointClass = $programPointClasses[$prgNo] ?? '';
                }
            @endphp
              @if($newProgramPoint)
              
                  @if($lastProgramNo !== null)
                      </div>
                  @endif
              
                  <div class="wall-right-point {{ $currentPointClass }}">
              
                  @php $lastProgramNo = $prgNo; @endphp
              
              @endif
              @if($desc && $lastDescription !== $desc)
                <h2 class="w_page-header mb-1">
                  <span class="lp-box fs-5">{{ $prgNo }}</span>
              
                  {{ $alt !== '' ? $alt : $desc }}
              
                  @if(!empty($couplesNo[$pos]))
                    (<i class="fa fa-female"></i><i class="fa fa-male"></i>
                    {{ $couplesNo[$pos] }})
                  @endif
                </h2>
              
                @php $lastDescription = $desc; @endphp
              @endif

              @if(!empty($round) && !empty($couples[$pos]))
                @php
                  $groupCount = count($couples[$pos]);
                  $danceLabel = trim($danceNames[$pos] ?? '');
                @endphp
              
                <table class="table mb-1 couples-table">
                  <tbody>
                    @foreach($couples[$pos] as $index => $group)
                      <tr>
                        @if($loop->first && $groupCount > 1 && empty($groupConst[$pos]))
                          <td class="wall-group-dance" rowspan="{{ $groupCount }}">
                            <div class="table-couples-main wall-group-dance-code">
                              {{ $danceLabel }}
                            </div>
                          </td>
                        @endif
              
                        <td class="couples-col-label {{ !empty($groupConst[$pos]) ? 'wall-fixed-group-label' : '' }}">
                          <div class="table-couples-main">
                            @if(!empty($groupConst[$pos]))
                              Grupa&nbsp;stała&nbsp;{{ $index+1 }}
                            @elseif($groupCount > 1)
                              Grupa&nbsp;{{ $index+1 }}
                            @else
                              Numery:
                            @endif
              
                            @if($groupCount > 1)
                              <span class="badge wall-group-count">
                                {{ count($group) }}
                              </span>
                            @endif
                          </div>
                        </td>
              
                        <td class="couples-col-numbers">
                          <div class="table-couples-main">
                            @foreach($group as $i => $couple)
                              {{ $couple->number }}@if(!$loop->last), @endif
                            @endforeach
                          </div>
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              @endif

            @endforeach

            @if($lastProgramNo !== null)
              </div>
            @endif

          @endif

        </div>
      </main>

    </div>
  </div>
@stop

@section('customScripts')
  <script src="{{ asset('js/wallRound.js') }}"></script>
  <script>
    window.wallRefreshTimer = @json(config('ptt.wallRefreshTimer'));
    window.colorSet  = @json(request()->input('colorSet'));
    window.divideFactor = @json(request()->input('divideFactor'));

    @if(!empty($rounds) && !empty($roundDescriptions[0]) && !empty($danceNames[0]))
      window.roundName = @json(($roundDescriptions[0] ?? '').', '.($danceNames[0] ?? ''));
    @endif
  </script>
@stop
