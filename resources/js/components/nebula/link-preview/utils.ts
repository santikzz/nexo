// a single url on its own line (no surrounding text) is what we unfurl into a card.
export const isBareUrl = (text: string): boolean =>
  /^https?:\/\/\S+$/i.test(text) && !/\s/.test(text);
