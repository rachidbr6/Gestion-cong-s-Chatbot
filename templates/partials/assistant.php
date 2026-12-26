<aside class="assistant" id="assistant" hidden aria-labelledby="assistant-title">
  <header class="assistant-head">
    <div>
      <h2 id="assistant-title">Assistant congés</h2>
      <p>Réponses tirées de vos données. Vos questions ne sont pas enregistrées.</p>
    </div>
    <button type="button" class="icon-button" data-close-assistant aria-label="Fermer l'assistant">
      <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
    </button>
  </header>
  <div class="assistant-log" aria-live="polite" data-assistant-log></div>
  <form class="assistant-form" data-assistant-form>
    <label class="visually-hidden" for="assistant-question">Votre question</label>
    <input id="assistant-question" name="question" type="text" maxlength="300" autocomplete="off" placeholder="Ex. combien de jours du 11 au 15 janvier ?" required>
    <button type="submit" class="button button-primary">Envoyer</button>
  </form>
</aside>
