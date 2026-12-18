"""
Text REST API (Python / Flask)

Serves the text that the PHP web page shows. The browser reads the text
aloud with its own built-in voices (Web Speech API), so no Google services
and no translation are used.

Endpoints
  GET /api/health            -> {"status": "ok"}
  GET /api/languages         -> [{"code": "en-US", "name": "English"}, ...]
  GET /api/texts?lang=ta-IN  -> {"lang": "ta-IN", "texts": ["...", ...]}
"""
from flask import Flask, jsonify, request
from flask_cors import CORS

app = Flask(__name__)
CORS(app)

# Text content per language (BCP-47 code -> name + paragraphs).
# Add or edit languages here; the web page picks them up automatically.
CONTENT = {
    "en-US": {
        "name": "English",
        "texts": [
            "Welcome! Click the speaker icon next to any paragraph to hear it read aloud.",
            "Learning is a treasure that will follow its owner everywhere.",
            "Practice makes a man perfect.",
        ],
    },
    "ta-IN": {
        "name": "தமிழ் (Tamil)",
        "texts": [
            "வணக்கம்! எந்த பத்தியையும் கேட்க அதன் அருகில் உள்ள ஒலிபெருக்கி குறியை அழுத்தவும்.",
            "கற்றது கைமண் அளவு, கல்லாதது உலகளவு.",
            "யாதும் ஊரே யாவரும் கேளிர்.",
        ],
    },
    "hi-IN": {
        "name": "हिन्दी (Hindi)",
        "texts": [
            "नमस्ते! किसी भी अनुच्छेद को सुनने के लिए उसके पास वाले स्पीकर आइकन पर क्लिक करें।",
            "ज्ञान ऐसा खज़ाना है जो हर जगह अपने मालिक के साथ जाता है।",
            "अभ्यास से ही इंसान परिपूर्ण बनता है।",
        ],
    },
    "te-IN": {
        "name": "తెలుగు (Telugu)",
        "texts": [
            "నమస్కారం! ఏ పేరాను అయినా వినడానికి దాని పక్కన ఉన్న స్పీకర్ గుర్తును నొక్కండి.",
            "విద్య లేని వాడు వింత పశువు.",
        ],
    },
    "ml-IN": {
        "name": "മലയാളം (Malayalam)",
        "texts": [
            "നമസ്കാരം! ഏതു ഖണ്ഡികയും കേൾക്കാൻ അതിനടുത്തുള്ള സ്പീക്കർ ചിഹ്നത്തിൽ ക്ലിക്ക് ചെയ്യുക.",
            "അറിവാണ് ഏറ്റവും വലിയ സമ്പത്ത്.",
        ],
    },
    "kn-IN": {
        "name": "ಕನ್ನಡ (Kannada)",
        "texts": [
            "ನಮಸ್ಕಾರ! ಯಾವುದೇ ಪ್ಯಾರಾವನ್ನು ಕೇಳಲು ಅದರ ಪಕ್ಕದ ಸ್ಪೀಕರ್ ಚಿಹ್ನೆಯನ್ನು ಒತ್ತಿ.",
            "ವಿದ್ಯೆಯೇ ಅತ್ಯಂತ ದೊಡ್ಡ ಸಂಪತ್ತು.",
        ],
    },
    "fr-FR": {
        "name": "Français (French)",
        "texts": [
            "Bienvenue ! Cliquez sur l'icône du haut-parleur pour écouter le texte.",
            "C'est en forgeant qu'on devient forgeron.",
        ],
    },
    "es-ES": {
        "name": "Español (Spanish)",
        "texts": [
            "¡Bienvenido! Haz clic en el icono del altavoz para escuchar el texto.",
            "La práctica hace al maestro.",
        ],
    },
    "de-DE": {
        "name": "Deutsch (German)",
        "texts": [
            "Willkommen! Klicken Sie auf das Lautsprechersymbol, um den Text zu hören.",
            "Übung macht den Meister.",
        ],
    },
}

DEFAULT_LANG = "en-US"


@app.get("/api/health")
def health():
    return jsonify({"status": "ok"})


@app.get("/api/languages")
def languages():
    return jsonify([{"code": c, "name": v["name"]} for c, v in CONTENT.items()])


@app.get("/api/texts")
def texts():
    lang = request.args.get("lang", DEFAULT_LANG)
    if lang not in CONTENT:
        return jsonify({"error": f"Unsupported language '{lang}'."}), 404
    return jsonify({"lang": lang, "texts": CONTENT[lang]["texts"]})


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000, debug=True)
