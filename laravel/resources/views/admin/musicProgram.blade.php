<div class="music-program-title">
  Program dla muzyki  
</div>

<table class="music-program-table">
    <thead>
        <tr>
            <th class="music-lp">Lp.</th>
            <th>Runda</th>
            <th>Tańce</th>
        </tr>
    </thead>

    @foreach($musicProgram as $item)
        <tbody class="music-program-point">
            <tr>
                <td class="music-lp font-print-24pt">
                    {{ $item['lp'] }}.
                </td>

                    <td class="music-categories">
                      @php
                          $previousSlot = null;
                      @endphp
                  
                      @foreach($item['categories'] as $category)
                          @php
                              $newSlot = $previousSlot !== null
                                  && $previousSlot != $category['slot'];
                  
                              $previousSlot = $category['slot'];
                          @endphp
                  
                          <div @class([
                              'music-category',
                              'music-new-slot' => $newSlot ])>
                              <span class="music-slot-cell">
                                  @if($category['group'] !== null)
                                      <span class="program-slot">
                                          {{ $category['slot'] }}
                                      </span>
                                  @endif
                              </span>
                  
                              <span class="music-description">
                                  {{ $category['description'] }}
                              </span>
                  
                          </div>
                      @endforeach
                  </td>

                <td class="music-dances">
                    @foreach($item['dances'] as $dance)
                        <span class="music-dance">{{ $dance }}</span>
                    @endforeach
                </td>
            </tr>
        </tbody>
    @endforeach
</table>