// Suggest a type only from explicit wording. The reviewer can override it.
window.rmSuggestMarkType = (body) => {
    const text = body.trim();
    if (!text) return 'must-fix';

    // "Can we make it darker?" asks for a change, however politely. "Can you
    // explain…" and "Should we…" want an answer.
    const request = /(?:^|[,;]\s*|\b(?:and|but|so)\s+)(?:please\s+)?(?:(?:can|could)\s+(?:we|you|this|it|that|these|those|the|there)|(?:would|will)\s+you)\b(?!\s+(?:please\s+)?(?:explain|tell|clarify|confirm|remind|say)\b)/i;

    // Praise and nothing else, sentence by sentence: "Love this", "These sections
    // are great!". Anything less sure stays a fix, because an agent leaves a keep alone.
    const praise = /^(?:(?:i\s+)?(?:(?:really|just)\s+)?love\s+(?:this|it|the|that|these|those|how)\b(?!.*\b(?:but|if|to|and|could|should|would|needs?|make|more|too|instead|except)\b).*|(?:(?:(?:this|it|that|these|those|they|the)\s+(?:[\w’'-]+\s+){0,3}?)?(?:is|are|looks?|feels?|reads?|works?)\s+)?(?:(?:so|really|very|just)\s+)*(?:great|good|perfect|excellent|beautiful|lovely|awesome|amazing|strong|nice)(?:\s+(?:job|work))?[.!]*)$/i;

    if (/^(?:please\s+)?(?:keep\s+(?:this|it|the)\b|leave\s+.+\s+(?:alone|as is)\b)|^(?:don['’]t|do not)\s+change\b/i.test(text)) return 'keep';
    if (/^(?:must\b|blocker\b|critical\b|required\b)|\b(?:must fix|blocking|broken)\b/i.test(text)) return 'must-fix';
    if (/^(?:optional\b|nit\b|nice to have\b|consider\b)|\bif there(?:['’]s| is) time\b/i.test(text)) return 'nit';

    const sentences = text.split(/(?<=[.!?])\s+|\n+/);
    if (request.test(sentences.at(-1))) return 'must-fix';
    if (/\?$/.test(text) || /^(?:question|why|what|how|(?:can|could|should|would)\s+(?:we|you|this|it))\b/i.test(text)) return 'question';
    if (sentences.every((sentence) => praise.test(sentence))) return 'keep';

    return 'must-fix';
};
