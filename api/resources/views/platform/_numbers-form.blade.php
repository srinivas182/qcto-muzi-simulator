{{-- LP-1b: "your own numbers": the visitor types them in; we never fill them in or claim a saving. --}}
<form class="nums" method="get" action="/your-numbers">
  <label>Learners per year<input type="number" name="learners" min="1" max="100000" inputmode="numeric" required value="{{ $result['learners'] ?? '' }}" placeholder="e.g. 120"></label>
  <label>Centres<input type="number" name="centres" min="1" max="500" inputmode="numeric" required value="{{ $result['centres'] ?? '' }}" placeholder="e.g. 3"></label>
  <label>Admin hours a week on registers, evidence and reports<input type="number" name="hours" min="1" max="2000" inputmode="numeric" required value="{{ $result['hours'] ?? '' }}" placeholder="e.g. 25"></label>
  <button class="btn b-gold" type="submit">Add It Up</button>
</form>
