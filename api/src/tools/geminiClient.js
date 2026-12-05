const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models';
const RETRY_DELAY_MS = 3000;

async function generate({ apiKey, model, prompt, schema, timeoutMs, maxOutputTokens }) {
  const res = await fetch(`${ENDPOINT}/${encodeURIComponent(model)}:generateContent`, {
    method: 'POST',
    // The key travels in a header, never in the URL: it stays out of access logs.
    headers: { 'content-type': 'application/json', 'x-goog-api-key': apiKey },
    body: JSON.stringify({
      contents: [{ parts: [{ text: prompt }] }],
      generationConfig: { temperature: 0, maxOutputTokens, responseMimeType: 'application/json', responseSchema: schema },
    }),
    signal: AbortSignal.timeout(timeoutMs),
  });
  if (!res.ok) throw Object.assign(new Error(`Gemini : HTTP ${res.status}`), { status: res.status });
  const body = await res.json();
  const candidate = body.candidates?.[0];
  const text = candidate?.content?.parts?.map(p => p.text ?? '').join('');
  if (!text) throw new Error(`Gemini : réponse vide${candidate?.finishReason ? ` (${candidate.finishReason})` : ''}`);
  return text;
}

const busy = err => err.status === 429 || err.status >= 500;

/**
 * One Gemini call (temperature 0, JSON constrained by `schema`); returns the raw JSON text. Retried once when the
 * service is busy (429 / 5xx), never for a refusal such as a bad key.
 *
 * With a `models` list the models are tried in order: one that is still busy after its retry leaves the call to the
 * next. A refused key (403) stops everything: the next model would be refused too.
 */
export async function askGemini({ apiKey, model, models, prompt, schema, timeoutMs, maxOutputTokens = 16384, retryDelayMs = RETRY_DELAY_MS }) {
  let failure;
  for (const target of models?.length ? models : [model]) {
    const call = { apiKey, model: target, prompt, schema, timeoutMs, maxOutputTokens };
    try {
      try {
        return await generate(call);
      } catch (err) {
        if (!busy(err)) throw err;
        await new Promise(resolve => setTimeout(resolve, retryDelayMs));
        return await generate(call);
      }
    } catch (err) {
      if (!busy(err)) throw err;
      failure = err;
    }
  }
  throw failure;
}