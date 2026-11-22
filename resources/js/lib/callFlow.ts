/** Shapes of a call flow (same as App\Models\CallFlow) and small helpers for the builder screen. */
export type FlowOption = {
    key: string;
    label: string;
    language: string | null;
    say: string;
    audio: string | null;
    action: 'department' | 'menu';
    group_id: number | null;
    campaign_id: number | null;
    menu: FlowMenu | null;
};
export type FlowMenu = { say: string; audio: string | null; options: FlowOption[] };
export type FlowMessage = { text: string | null; audio: string | null; language: string };

export const emptyMenu = (): FlowMenu => ({ say: '', audio: null, options: [] });

const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
export const allKeys = KEYS;

export function nextKey(menu: FlowMenu): string {
    return KEYS.find((key) => !menu.options.some((o) => o.key === key)) ?? '1';
}

/** "For Hindi press 2", in that language. Used as the first suggestion; the Admin can change it. */
export const languagePrompt: Record<string, (key: string) => string> = {
    en: (key) => `For English, press ${key}.`,
    hi: (key) => `हिन्दी के लिए ${key} दबाएँ।`,
    kn: (key) => `ಕನ್ನಡಕ್ಕಾಗಿ ${key} ಒತ್ತಿ.`,
    ta: (key) => `தமிழுக்கு ${key} அழுத்தவும்.`,
    te: (key) => `తెలుగు కోసం ${key} నొక్కండి.`,
    ml: (key) => `മലയാളത്തിന് ${key} അമർത്തുക.`,
    bn: (key) => `বাংলার জন্য ${key} টিপুন।`,
    or: (key) => `ଓଡ଼ିଆ ପାଇଁ ${key} ଦବାନ୍ତୁ।`,
    as: (key) => `অসমীয়াৰ বাবে ${key} টিপক।`,
    gu: (key) => `ગુજરાતી માટે ${key} દબાવો.`,
    mr: (key) => `मराठीसाठी ${key} दाबा.`,
    pa: (key) => `ਪੰਜਾਬੀ ਲਈ ${key} ਦਬਾਓ।`,
};

/** "For Sales, press 1" in the language of the menu: the suggestion when a key gets its name. */
const namePrompt: Record<string, (name: string, key: string) => string> = {
    en: (name, key) => `For ${name}, press ${key}.`,
    hi: (name, key) => `${name} के लिए ${key} दबाएँ।`,
    kn: (name, key) => `${name}ಗಾಗಿ ${key} ಒತ್ತಿ.`,
    ta: (name, key) => `${name} என்றால் ${key} அழுத்தவும்.`,
    te: (name, key) => `${name} కోసం ${key} నొక్కండి.`,
    ml: (name, key) => `${name} ആണെങ്കിൽ ${key} അമർത്തുക.`,
    bn: (name, key) => `${name}-এর জন্য ${key} টিপুন।`,
    or: (name, key) => `${name} ପାଇଁ ${key} ଦବାନ୍ତୁ।`,
    as: (name, key) => `${name}ৰ বাবে ${key} টিপক।`,
    gu: (name, key) => `${name} માટે ${key} દબાવો.`,
    mr: (name, key) => `${name} साठी ${key} दाबा.`,
    pa: (name, key) => `${name} ਲਈ ${key} ਦਬਾਓ।`,
};

export function suggestWords(option: FlowOption, menuLanguage: string): void {
    if (option.label && !option.say && !option.audio) {
        option.say = (namePrompt[menuLanguage] ?? namePrompt.en)(option.label, option.key);
    }
}

export function newOption(menu: FlowMenu, language: { code: string; name: string } | null = null): FlowOption {
    const key = nextKey(menu);

    return {
        key,
        label: language?.name ?? '',
        language: language?.code ?? null,
        say: language ? (languagePrompt[language.code]?.(key) ?? '') : '',
        audio: null,
        action: 'department',
        group_id: null,
        campaign_id: null,
        menu: null,
    };
}

/** Reads the messages aloud one after another (recorded file, or the text in its language). */
export async function speak(messages: FlowMessage[], isCurrent: () => boolean): Promise<void> {
    for (const message of messages) {
        if (!isCurrent()) {
            return;
        }
        await (message.audio ? playFile(message.audio) : sayText(message.text ?? '', message.language));
    }
}

let playing: HTMLAudioElement | null = null;

export function stopSpeaking(): void {
    window.speechSynthesis?.cancel();
    playing?.pause();
    playing = null;
}

function playFile(url: string): Promise<void> {
    return new Promise((done) => {
        playing = new Audio(url);
        playing.onended = playing.onpause = playing.onerror = () => done();
        playing.play().catch(() => done());
    });
}

function sayText(text: string, language: string): Promise<void> {
    return new Promise((done) => {
        if (!text || !window.speechSynthesis) {
            return done();
        }
        const words = new SpeechSynthesisUtterance(text);
        words.lang = `${language}-IN`;
        words.onend = words.onerror = () => done();
        window.speechSynthesis.speak(words);
    });
}
