async function api(url, opts = {}) {
  const headers = { "Content-Type": "application/json" };
  // Gost nema nonce (keširana stranica) — bez zaglavlja REST ga tretira kao gosta umesto 403.
  if (quizSettings.nonce) headers["X-WP-Nonce"] = quizSettings.nonce;
  const res = await fetch(url, {
    method: opts.method || "GET",
    headers,
    credentials: "same-origin",
    body: opts.body ? JSON.stringify(opts.body) : undefined,
  });
  let data = {};
  try {
    data = await res.json();
  } catch (e) {}
  if (!res.ok)
    throw new Error((data && (data.message || data.code)) || "Greška.");
  return data;
}

const Templates = {
  introScreen: (quiz) => `
    <div class="ygv-quiz-card fade-in">
      ${
        quiz.featured_image
          ? `
        <div class="ygv-quiz-header" style="background-image: url('${quiz.featured_image}');">
          <span class="ygv-quiz-badge" style="background-color: var(--quiz-primary-color);">
            ${quiz.category_name}
          </span>
        </div>
      `
          : `
        <div class="ygv-quiz-header">
          <span class="ygv-quiz-badge" style="background-color: var(--quiz-primary-color);">
            ${quiz.category_name}
          </span>
        </div>
      `
      }
      
      <div class="ygv-quiz-body">
        <h2 class="ygv-quiz-title">${quiz.title}</h2>
        <p class="ygv-quiz-description">${quiz.description}</p>
        
        <div class="ygv-quiz-meta">
          <div class="ygv-quiz-meta-item">
            <i class="ri-file-list-3-line"></i>
            <span>${quiz.num_questions} pitanja</span>
          </div>
          <div class="ygv-quiz-meta-item">
            <i class="ri-time-line"></i>
            <span>${quiz.time_per_question}s po pitanju</span>
          </div>
          ${
            quiz.quiz_difficulty
              ? `
            <div class="ygv-quiz-meta-item">
              <i class="ri-star-line"></i>
              <span>${quiz.quiz_difficulty}</span>
            </div>
          `
              : ""
          }
        </div>
        
        <button id="start-btn" class="ygv-btn-primary" style="background-color: var(--quiz-primary-color);">
          Započni Kviz
          <i class="ri-arrow-right-line"></i>
        </button>
      </div>
    </div>
  `,

  questionScreen: (question, current, total, timeLeft) => `
    <div class="ygv-quiz-question fade-in">
      <div class="ygv-quiz-progress">
        <div class="ygv-quiz-progress-bar" style="width: ${
          (current / total) * 100
        }%; background-color: var(--quiz-primary-color);"></div>
      </div>
      
      <div class="ygv-quiz-timer">
        <svg class="ygv-timer-ring" width="80" height="80">
          <circle class="ygv-timer-ring-bg" cx="40" cy="40" r="36"></circle>
          <circle class="ygv-timer-ring-progress" cx="40" cy="40" r="36" style="stroke: var(--quiz-primary-color);"></circle>
        </svg>
        <span class="ygv-timer-text" id="timer">${timeLeft}</span>
      </div>
      
      <p class="ygv-question-counter">Pitanje ${current} od ${total}</p>
      <h3 class="ygv-question-title">${question.title}</h3>
      
      <div id="answers" class="ygv-answers-grid"></div>
    </div>
  `,

  waitScreen: (step, total, timeLeft = 1.5) => `
    <div class="ygv-wait-screen fade-in">
      <h3>Sledeće pitanje</h3>
      <div class="ygv-countdown-circle">
        <svg width="120" height="120">
          <circle class="ygv-countdown-bg" cx="60" cy="60" r="54"></circle>
          <circle class="ygv-countdown-progress" cx="60" cy="60" r="54" style="stroke: var(--quiz-primary-color);"></circle>
        </svg>
        <span class="ygv-countdown-text" id="countdownTimer">${timeLeft}</span>
      </div>
      <p>Pitanje ${step} od ${total}</p>
    </div>
  `,

  summaryScreen: (score, total, isGuest = false, quizId = null, canShare = false) => {
    const percent = (score / total) * 100;
    let icon, iconClass, title;

    if (percent >= 70) {
      icon = "ri-trophy-line";
      iconClass = "success";
      title = "Odličan rezultat!";
    } else if (percent >= 40) {
      icon = "ri-thumb-up-line";
      iconClass = "neutral";
      title = "Dobar pokušaj!";
    } else {
      icon = "ri-emotion-unhappy-line";
      iconClass = "fail";
      title = "Probaj ponovo!";
    }

    return `
    <div class="ygv-quiz-summary fade-in">
      <div class="ygv-summary-icon">
        <i class="${icon} yuv-result-icon ${iconClass}"></i>
      </div>
      <h2>${title}</h2>
      <div class="ygv-summary-score">
        <span class="ygv-score-number">${score}</span>
        <span class="ygv-score-divider">/</span>
        <span class="ygv-score-total">${total}</span>
      </div>
      <p class="ygv-summary-percent">${Math.round(percent)}% tačnih odgovora</p>
      
      ${
        canShare
          ? `
        <div class="ygv-summary-actions">
          <button type="button" class="ygv-btn-primary ygv-share-btn" data-ygv-share style="background-color: var(--quiz-primary-color);">
            <i class="ri-share-forward-line" aria-hidden="true"></i>
            Podeli rezultat
          </button>
          <div class="ygv-share-fallback" hidden>
            <button type="button" class="ygv-share-opt" data-ygv-share-copy><i class="ri-link" aria-hidden="true"></i><span>Kopiraj link</span></button>
            <a class="ygv-share-opt" data-ygv-share-wa target="_blank" rel="noopener"><i class="ri-whatsapp-line" aria-hidden="true"></i><span>WhatsApp</span></a>
            <a class="ygv-share-opt" data-ygv-share-fb target="_blank" rel="noopener"><i class="ri-facebook-circle-line" aria-hidden="true"></i><span>Facebook</span></a>
          </div>
          <p class="ygv-share-status" role="status" aria-live="polite"></p>
          <button type="button" class="ygv-btn-secondary ygv-retry-btn" onclick="window.ygvRestartQuiz('${quizId}')">
            Pokušaj ponovo
          </button>
        </div>
      `
          : `
        <button class="ygv-btn-primary" onclick="window.ygvRestartQuiz('${quizId}')" style="background-color: var(--quiz-primary-color); margin-top: 20px;">
          Pokušaj ponovo
        </button>
      `
      }
      <div class="ygv-next" data-ygv-next hidden></div>
      ${
        isGuest
          ? `
        <div class="ygv-guest-cta">
          <p class="ygv-guest-cta-text">Želiš još kvizova i čuvanje rezultata?</p>
          <a href="/registracija" class="ygv-guest-cta-btn">Kreiraj Nalog Besplatno</a>
        </div>
      `
          : ""
      }
    </div>
  `;
  },

  loginPrompt: () => `
    <div class="ygv-login-prompt fade-in">
      <div class="ygv-login-icon">
        <i class="ri-lock-2-line yuv-result-icon" style="color: var(--quiz-primary-color);"></i>
      </div>
      <h2>Za ovaj kviz je potrebna prijava</h2>
      <p>Prijavite se da biste igrali i osvajali bodove.</p>
      <div class="ygv-login-buttons">
        <a href="/login" class="ygv-btn-primary" style="background-color: var(--quiz-primary-color);">
          Prijavi se
        </a>
        <a href="/registracija" class="ygv-btn-secondary">
          Registruj se
        </a>
      </div>
    </div>
  `,
};

class Quiz {
  constructor(apiUrl, quizId) {
    this.apiUrl = apiUrl;
    this.quizId = quizId;
    this.quizData = null;
    this.currentStep = 0;
    this.userAnswers = [];
    this.score = 0;
    this.timePerQuestion = 10;
    this.attemptId = null;
    this.categoryColor = "#6A0DAD";
    this.allowGuestPlay = false;
    this.isGuest = false;

    this.setupQuizContainer();
    this.controller = new QuizController(this);
    this.fetchQuizData();
  }

  async startAttempt() {
    try {
      const r = await api(`${this.apiUrl}/quiz/${this.quizId}/start`, {
        method: "POST",
      });
      this.attemptId = r.attempt_id;
      this.isGuest = r.is_guest || false;
      window.dispatchEvent(new CustomEvent("ygv:state:changed"));
      return r;
    } catch (error) {
      // Check for guest access restriction errors
      if (
        error.message &&
        (error.message.includes("prijavljeni") ||
          error.message.includes("login") ||
          error.message.includes("prijavite") ||
          error.message.includes("Morate biti") ||
          error.message.includes("restricted") ||
          error.message.includes("guests"))
      ) {
        this.controller.showLoginPrompt();
        throw error;
      }
      throw error;
    }
  }

  async submitAttempt() {
    if (!this.attemptId) return;
    const body = {
      attempt_id: this.attemptId,
      correct: this.score,
      total: this.quizData.length,
    };
    const r = await api(`${this.apiUrl}/quiz/${this.quizId}/submit`, {
      method: "POST",
      body,
    });
    if (r.is_guest) {
      console.log("Guest result:", r.message);
    }
    window.dispatchEvent(new CustomEvent("ygv:state:changed"));
    return r;
  }

  setupQuizContainer() {
    if (!document.querySelector(".cs-quiz-wrapper")) {
      document.body.insertAdjacentHTML(
        "beforeend",
        `<div class="cs-quiz">
                    <div class="cs-quiz-wrapper">
                        <div class="cs-quiz-topbar">
                            <div class="cs-step-counter" id="quiz-counter"></div>
                             <div class="cs-controlls">
                              <button class="cs-close-button"><i class="ri-close-line"></i></button>
                             </div>
                        </div>
                        <div class="cs-quiz-container"></div>
                    </div>
                </div>`
      );
    }

    this.wrapper = document.querySelector(".cs-quiz-wrapper");
    this.topBar = this.wrapper.querySelector(".cs-quiz-topbar");
    this.controllsBar = this.wrapper.querySelector(".cs-controlls");
    this.counter = this.wrapper.querySelector("#quiz-counter");
    this.container = this.wrapper.querySelector(".cs-quiz-container");

    // Attach close event listener
    this.closeButton = this.wrapper.querySelector(".cs-close-button");
    this.closeButton.addEventListener("click", () => {
      this.stopSounds();
      this.closeQuiz();
    });
  }

  stopSounds() {
    if (this.controller?.sounds) {
      Object.values(this.controller.sounds).forEach((s) => {
        s.pause();
        s.currentTime = 0;
      });
    }
  }

  closeQuiz() {
    clearInterval(this.controller.timer);

    const quizElement = document.querySelector(".cs-quiz");
    if (quizElement) {
      quizElement.remove();
    }
    this.quizData = null;
    this.currentStep = 0;
    this.userAnswers = [];
    this.score = 0;
  }

  updateQuestionCounter() {
    if (this.counter) {
      this.counter.innerText = `${this.currentStep + 1} / ${
        this.quizData.length
      }`;
    }
  }

  async fetchQuizData() {
    try {
      const response = await fetch(`${this.apiUrl}/quiz/${this.quizId}?_=${Date.now()}`);
      const data = await response.json();

      if (!data.success || !data.questions?.length) {
        throw new Error("No questions found.");
      }

      this.quizTitle = data.title;
      this.quizPermalink = data.permalink || "";
      this.quizNext = Array.isArray(data.next) ? data.next : [];
      this.quizDescription = data.description;
      this.quizImage = data.featured_image;
      this.quizData = data.questions;
      this.quizDifficulty = data.quiz_difficulty;
      this.categoryColor = data.category_color || "#6A0DAD";
      this.categoryName = data.category_name || "Opšte";
      this.timePerQuestion = data.time_per_question || 10;
      this.allowGuestPlay = data.allow_guest_play || false;

      // Inject color as CSS variable
      this.wrapper.style.setProperty(
        "--quiz-primary-color",
        this.categoryColor
      );

      this.updateQuestionCounter();
      this.controller.showIntroScreen();
    } catch (error) {
      this.controller.showError("Failed to load quiz.");
    }
  }
}
class QuizController {
  constructor(quiz) {
    this.quiz = quiz;
    this.container = quiz.container;
    this.isMuted = localStorage.getItem("quizMuted") === "true";

    this.sounds = {
      correct: this.loadSound("correct.mp3"),
      wrong: this.loadSound("wrong.mp3"),
      background: this.loadSound("background.mp3", true, 0.2),
    };

    this.createMuteButton();
  }

  showError(message) {
    console.error("Quiz Error:", message); // Good to log the error too

    // Display the error message within the quiz container
    this.container.innerHTML = `
            <div class="cs-quiz-error fade-in">
                <h2>Greška!</h2> 
                <p>${message}</p>
                <p>Molimo pokušajte ponovo kasnije.</p> 
                <button class="cs-main-button" onclick="window.location.reload()">Osvežite Stranicu</button> 
                
            </div>
        `;
    // You might want to hide other UI elements like the counter if an error occurs
    if (this.quiz && this.quiz.counter) {
      this.quiz.counter.classList.remove("cs-show");
    }
    // Stop background sound if playing
    if (this.sounds && this.sounds.background) {
      this.sounds.background.pause();
      this.sounds.background.currentTime = 0; // Reset playback position
    }
  }

  loadSound(fileName, loop = false, volume = 1.0) {
    const sound = new Audio(quizSettings.soundPath + fileName);
    sound.loop = loop;
    sound.volume = volume;
    sound.muted = this.isMuted;
    return sound;
  }

  createMuteButton() {
    const muteButton = document.createElement("button");
    muteButton.innerHTML = this.isMuted
      ? '<i class="ri-volume-mute-line"></i>'
      : '<i class="ri-volume-up-line"></i>';
    muteButton.classList.add("cs-mute-button");
    muteButton.onclick = () => this.toggleMute(muteButton);

    this.quiz.controllsBar.appendChild(muteButton);
  }

  toggleMute(button) {
    this.isMuted = !this.isMuted;
    localStorage.setItem("quizMuted", this.isMuted);
    button.innerHTML = this.isMuted
      ? '<i class="ri-volume-mute-line"></i>'
      : '<i class="ri-volume-up-line"></i>';
    Object.values(this.sounds).forEach((sound) => (sound.muted = this.isMuted));
  }

  showIntroScreen() {
    this.container.innerHTML = Templates.introScreen({
      title: this.quiz.quizTitle,
      description: this.quiz.quizDescription,
      featured_image: this.quiz.quizImage,
      category_name: this.quiz.categoryName,
      num_questions: this.quiz.quizData.length,
      time_per_question: this.quiz.timePerQuestion,
      quiz_difficulty: this.quiz.quizDifficulty,
    });

    document.getElementById("start-btn").addEventListener("click", async () => {
      try {
        await this.quiz.startAttempt();
        this.startQuiz();
      } catch (e) {
        // Check if it's a login/access error - if so, login prompt is already shown
        const isLoginError =
          e.message &&
          (e.message.includes("prijavljeni") ||
            e.message.includes("login") ||
            e.message.includes("prijavite") ||
            e.message.includes("Morate biti") ||
            e.message.includes("restricted") ||
            e.message.includes("guests"));

        if (!isLoginError) {
          this.showError(e.message || "Neuspešno pokretanje kviza.");
        }
      }
    });
  }

  showLoginPrompt() {
    this.container.innerHTML = Templates.loginPrompt();
  }

  startQuiz() {
    if (!this.isMuted) this.sounds.background.play();
    this.quiz.updateQuestionCounter();

    this.quiz.counter.classList.add("cs-show");

    this.showQuestion();
  }

  showQuestion() {
    this.quiz.updateQuestionCounter();
    const question = this.quiz.quizData[this.quiz.currentStep];
    this.container.innerHTML = Templates.questionScreen(
      question,
      this.quiz.currentStep + 1,
      this.quiz.quizData.length,
      this.quiz.timePerQuestion
    );

    const answersContainer = document.getElementById("answers");
    question.answers.forEach((answer) => {
      const button = document.createElement("button");
      button.innerText = answer;
      button.classList.add("cs-answer-btn");
      button.addEventListener("click", () => this.checkAnswer(button, answer));
      answersContainer.appendChild(button);
    });

    this.startTimer();
  }

  startTimer() {
    clearInterval(this.timer);
    const timerDisplay = document.getElementById("timer");
    const progressRing = document.querySelector(".ygv-timer-ring-progress");
    let timeLeft = this.quiz.timePerQuestion;
    const maxTime = this.quiz.timePerQuestion;

    const radius = 36,
      circumference = 2 * Math.PI * radius;
    if (progressRing) {
      progressRing.style.strokeDasharray = `${circumference}`;
      progressRing.style.strokeDashoffset = 0;
    }

    this.timer = setInterval(() => {
      timeLeft--;
      if (timerDisplay) timerDisplay.innerText = timeLeft;
      if (progressRing) {
        progressRing.style.strokeDashoffset =
          ((maxTime - timeLeft) / maxTime) * circumference;
      }
      if (timeLeft <= 0) {
        clearInterval(this.timer);
        this.markTimeoutAsWrong();
      }
    }, 1000);
  }

  disableAllButtons() {
    document
      .querySelectorAll(".cs-answer-btn")
      .forEach((btn) => (btn.disabled = true));
  }

  highlightCorrectAnswer(correctAnswer) {
    document.querySelectorAll(".cs-answer-btn").forEach((btn) => {
      if (btn.innerText === correctAnswer) btn.classList.add("cs-correct");
    });
  }

  markTimeoutAsWrong() {
    const question = this.quiz.quizData[this.quiz.currentStep];
    this.disableAllButtons();
    this.highlightCorrectAnswer(question.answers[question.correct]);

    this.sounds.wrong.play();
    this.quiz.userAnswers.push({
      question: question.title,
      selected: "(No Answer)",
      correct: question.answers[question.correct],
      isCorrect: false,
    });

    setTimeout(() => this.nextQuestion(), 2000);
  }

  checkAnswer(button, selectedAnswer) {
    clearInterval(this.timer);
    const question = this.quiz.quizData[this.quiz.currentStep];

    // ✅ Fix: Ensure we always compare against the actual correct answer
    const correctAnswer = question.answers[question.correct];
    const isCorrect = selectedAnswer === correctAnswer;

    this.disableAllButtons();

    if (isCorrect) {
      button.classList.add("cs-correct");
      this.sounds.correct.play();
      this.quiz.score++;
    } else {
      button.classList.add("cs-wrong");
      this.sounds.wrong.play();
      this.highlightCorrectAnswer(correctAnswer); // ✅ Now highlights the actual correct answer
    }

    this.quiz.userAnswers.push({
      question: question.title,
      selected: selectedAnswer,
      correct: correctAnswer, // ✅ Ensure correct answer is properly stored
      isCorrect,
    });

    setTimeout(() => this.nextQuestion(), 1500);
  }

  nextQuestion() {
    this.quiz.currentStep++;

    if (this.quiz.currentStep < this.quiz.quizData.length) {
      this.showWaitingScreen();
    } else {
      this.showSummary();
    }
  }

  showWaitingScreen() {
    this.quiz.updateQuestionCounter();
    let countdownTime = 1.5;
    this.container.innerHTML = Templates.waitScreen(
      this.quiz.currentStep + 1,
      this.quiz.quizData.length,
      countdownTime
    );

    const countdownDisplay = document.getElementById("countdownTimer");
    const progressRing = document.querySelector(".ygv-countdown-progress");
    const maxTime = countdownTime;
    const circumference = 2 * Math.PI * 54;

    progressRing.style.strokeDasharray = circumference;
    progressRing.style.strokeDashoffset = 0;

    let countdownTimer = setInterval(() => {
      countdownTime -= 0.5;
      countdownDisplay.innerText = countdownTime;

      // ✅ Update progress ring (keeps shrinking)
      progressRing.style.strokeDashoffset =
        ((maxTime - countdownTime) / maxTime) * circumference;

      if (countdownTime <= 0) {
        clearInterval(countdownTimer);
        this.showQuestion(); // ✅ Move to next question after countdown
      }
    }, 500);
  }

  async showSummary() {
    try {
      await this.quiz.submitAttempt();
    } catch (e) {
      console.error(e);
    }
    const canShare = !!this.quiz.quizPermalink;
    this.container.innerHTML = Templates.summaryScreen(
      this.quiz.score,
      this.quiz.quizData.length,
      this.quiz.isGuest,
      this.quiz.quizId,
      canShare
    );
    this.sounds.background.pause();
    ygvMarkPlayed(this.quiz.quizId);
    ygvRenderNext(this.container, this.quiz.quizNext, this.quiz.isGuest);
    if (canShare) {
      ygvBindShare(this.container, {
        quizId: this.quiz.quizId,
        title: this.quiz.quizTitle,
        permalink: this.quiz.quizPermalink,
        score: this.quiz.score,
        total: this.quiz.quizData.length,
      });
    }
  }
}

document.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll(".cs-quiz-card").forEach((card) => {
    const btnWrap = card.querySelector(".cs-quiz-button");
    if (!btnWrap) return;

    const anchor = btnWrap.querySelector("a") || btnWrap;

    // Prefer data-quiz-id on the card if you can add it in Elementor (Advanced → Attributes → data-quiz-id = {{ID}})
    const idFromData = card.dataset.quizId;
    const idFromHidden = card.querySelector(".cs-quiz-id")?.textContent?.trim();
    const idFromClass = (card.className.match(/post-(\d+)/) || [])[1];
    const quizId = idFromData || idFromHidden || idFromClass;

    if (!quizId) {
      console.error("Quiz ID not found for card:", card);
      return;
    }

    anchor.addEventListener("click", (e) => {
      e.preventDefault(); // prevent href="#" jump
      if (anchor.classList.contains("is-busy")) return; // guard double click
      anchor.classList.add("is-busy");

      // close any running quiz instance
      if (window.currentQuiz?.stopSounds) window.currentQuiz.stopSounds();
      if (window.currentQuiz?.closeQuiz) window.currentQuiz.closeQuiz();

      window.currentQuiz = new Quiz(quizSettings.apiUrl, quizId);

      setTimeout(() => anchor.classList.remove("is-busy"), 800);
    });
  });
});

// ✅ Expose Quiz class globally for quiz grid and other integrations
window.Quiz = Quiz;

// Global handler for .ygv-quiz-start-btn — works on homepage, archive, everywhere
document.addEventListener("click", (e) => {
  const btn = e.target.closest(".ygv-quiz-start-btn");
  if (!btn) return;
  e.preventDefault();
  e.stopPropagation();

  if (btn.dataset.locked === "true") {
    ygvShowLoginModal();
    return;
  }

  const quizId = btn.dataset.quizId;
  if (!quizId || !window.Quiz || !window.quizSettings?.apiUrl) return;
  if (window.currentQuiz?.stopSounds) window.currentQuiz.stopSounds();
  if (window.currentQuiz?.closeQuiz) window.currentQuiz.closeQuiz();

  try {
    window.currentQuiz = new window.Quiz(window.quizSettings.apiUrl, quizId);
  } catch (err) {
    console.error("Quiz launch error:", err);
  }
});

// Naslov kartice je pravi link ka stranici kviza (za Google i za otvaranje u novom tabu),
// ali običan klik i dalje odmah otvara kviz u prozoru — kao klik na dugme iste kartice.
document.addEventListener("click", (e) => {
  const link = e.target.closest(".ygv-quiz-card__title-link");
  if (!link) return;
  if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
  const btn = link.closest(".ygv-quiz-card")?.querySelector(".ygv-quiz-start-btn");
  if (!btn) return;
  e.preventDefault();
  btn.click();
});

function ygvShowLoginModal() {
  let modal = document.getElementById("ygv-login-modal");

  if (!modal) {
    const loginUrl    = window.quizSettings?.loginUrl    || "/wp-login.php";
    const registerUrl = window.quizSettings?.registerUrl || "/wp-login.php?action=register";

    modal = document.createElement("div");
    modal.id = "ygv-login-modal";
    modal.innerHTML = `
      <div class="ygv-lm__backdrop"></div>
      <div class="ygv-lm__box" role="dialog" aria-modal="true">
        <button class="ygv-lm__close" aria-label="Zatvori">✕</button>
        <div class="ygv-lm__icon">🔒</div>
        <h3 class="ygv-lm__title">Potrebna prijava</h3>
        <p class="ygv-lm__text">
          Prijavite se ili kreirajte nalog kako biste igrali kvizove,
          čuvali rezultate i osvajali XP.
        </p>
        <div class="ygv-lm__actions">
          <a href="${loginUrl}"    class="ygv-lm__btn ygv-lm__btn--primary">Prijavi se</a>
          <a href="${registerUrl}" class="ygv-lm__btn ygv-lm__btn--secondary">Registruj se</a>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    modal.querySelector(".ygv-lm__backdrop").addEventListener("click", () =>
      modal.classList.remove("is-open")
    );
    modal.querySelector(".ygv-lm__close").addEventListener("click", () =>
      modal.classList.remove("is-open")
    );
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") modal.classList.remove("is-open");
    });
  }

  modal.classList.add("is-open");
}

/**
 * „Sledeći kviz“ na ekranu rezultata. Server šalje do 8 kandidata (ista kategorija, prvo za goste,
 * pa najigraniji); ovde se preskaču kvizovi odigrani u ovoj poseti i prikazuju 3.
 * Klik otvara sledeći kviz odmah u prozoru; link vodi na stranicu kviza (novi tab, bez JS-a).
 */
const YGV_PLAYED_KEY = "ygv_played_quizzes";

function ygvPlayedIds() {
  try {
    const v = JSON.parse(sessionStorage.getItem(YGV_PLAYED_KEY) || "[]");
    return Array.isArray(v) ? v.map(String) : [];
  } catch (e) {
    return [];
  }
}

function ygvMarkPlayed(quizId) {
  if (!quizId) return;
  try {
    const ids = ygvPlayedIds().filter((id) => id !== String(quizId));
    ids.push(String(quizId));
    sessionStorage.setItem(YGV_PLAYED_KEY, JSON.stringify(ids.slice(-50)));
  } catch (e) {}
}

function ygvEsc(v) {
  return String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
}

function ygvPickNext(next, played, count = 3) {
  const seen = new Set(played.map(String));
  const fresh = (next || []).filter((q) => q && !seen.has(String(q.id)));
  return (fresh.length >= count ? fresh : fresh.concat((next || []).filter((q) => q && seen.has(String(q.id))))).slice(0, count);
}

function ygvRenderNext(root, next, isGuest) {
  const slot = root.querySelector("[data-ygv-next]");
  if (!slot) return;
  const picks = ygvPickNext(next, ygvPlayedIds());
  if (!picks.length) return;

  slot.innerHTML =
    '<h3 class="ygv-next__label">Sledeći kviz</h3><div class="ygv-next__list">' +
    picks
      .map((q) => {
        const locked = isGuest && !q.guest_ok;
        const img = q.image
          ? '<img src="' + ygvEsc(q.image) + '" alt="" loading="lazy" decoding="async">'
          : '<i class="ri-question-line" aria-hidden="true"></i>';
        return (
          '<a class="ygv-next__card" href="' + ygvEsc(q.permalink) + '" data-ygv-next-id="' + ygvEsc(q.id) +
          '" style="--next-color:' + ygvEsc(q.category_color || "#4456A6") + '">' +
          '<span class="ygv-next__img">' + img + "</span>" +
          '<span class="ygv-next__body">' +
          (q.category_name ? '<span class="ygv-next__cat">' + ygvEsc(q.category_name) + "</span>" : "") +
          '<span class="ygv-next__title">' + ygvEsc(q.title) + "</span>" +
          '<span class="ygv-next__meta">' + ygvEsc(q.questions) + " pitanja" +
          (locked ? ' · <i class="ri-lock-line" aria-hidden="true"></i> uz nalog' : "") + "</span>" +
          "</span>" +
          '<i class="ri-arrow-right-line ygv-next__go" aria-hidden="true"></i>' +
          "</a>"
        );
      })
      .join("") +
    "</div>";
  slot.hidden = false;

  slot.querySelectorAll("[data-ygv-next-id]").forEach((a) => {
    a.addEventListener("click", (e) => {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      window.ygvRestartQuiz(a.getAttribute("data-ygv-next-id"));
    });
  });
}

/**
 * Deljenje rezultata. Link je stranica kviza sa ?rezultat=8-10 — server za nju pravi karticu
 * rezultata (og:image). Telefon: meni za deljenje; računar: kopiraj / WhatsApp / Facebook.
 */
function ygvShareUrl(permalink, score, total) {
  const u = new URL(permalink, window.location.origin);
  u.searchParams.set("rezultat", score + "-" + total);
  return u.toString();
}

function ygvShareText(title, score, total) {
  const challenge = score >= total ? "Možeš li i ti?" : "Možeš li bolje?";
  return "Moj rezultat: " + score + "/" + total + " na kvizu „" + title + "“. " + challenge;
}

function ygvCountShare(quizId) {
  try {
    const headers = { "Content-Type": "application/json" };
    if (window.quizSettings?.nonce) headers["X-WP-Nonce"] = window.quizSettings.nonce;
    fetch(window.quizSettings.apiUrl + "/quiz/" + quizId + "/share", {
      method: "POST",
      headers,
      credentials: "same-origin",
      keepalive: true,
    }).catch(() => {});
  } catch (e) {}
}

async function ygvCopy(text) {
  if (navigator.clipboard && window.isSecureContext) {
    await navigator.clipboard.writeText(text);
    return;
  }
  const ta = document.createElement("textarea");
  ta.value = text;
  ta.setAttribute("readonly", "");
  ta.style.position = "fixed";
  ta.style.opacity = "0";
  document.body.appendChild(ta);
  ta.select();
  const ok = document.execCommand("copy");
  ta.remove();
  if (!ok) throw new Error("copy");
}

function ygvBindShare(root, r) {
  const btn = root.querySelector("[data-ygv-share]");
  const panel = root.querySelector(".ygv-share-fallback");
  const status = root.querySelector(".ygv-share-status");
  if (!btn || !panel) return;

  const url = ygvShareUrl(r.permalink, r.score, r.total);
  const text = ygvShareText(r.title, r.score, r.total);
  const say = (msg) => {
    if (status) status.textContent = msg;
  };

  const wa = panel.querySelector("[data-ygv-share-wa]");
  const fb = panel.querySelector("[data-ygv-share-fb]");
  if (wa) wa.href = "https://wa.me/?text=" + encodeURIComponent(text + " " + url);
  if (fb) fb.href = "https://www.facebook.com/sharer/sharer.php?u=" + encodeURIComponent(url);
  [wa, fb].forEach((a) => a && a.addEventListener("click", () => ygvCountShare(r.quizId)));

  const copyBtn = panel.querySelector("[data-ygv-share-copy]");
  if (copyBtn) {
    copyBtn.addEventListener("click", async () => {
      try {
        await ygvCopy(text + " " + url);
        say("Link je kopiran. Nalepi ga u poruku.");
        ygvCountShare(r.quizId);
      } catch (e) {
        say(url);
      }
    });
  }

  btn.addEventListener("click", async () => {
    if (navigator.share) {
      try {
        await navigator.share({ title: r.title, text, url });
        ygvCountShare(r.quizId);
        return;
      } catch (e) {
        if (e && e.name === "AbortError") return; // korisnik je zatvorio meni
      }
    }
    panel.hidden = !panel.hidden;
    btn.setAttribute("aria-expanded", panel.hidden ? "false" : "true");
  });
}

window.ygvRestartQuiz = function (quizId) {
  if (window.currentQuiz?.stopSounds) window.currentQuiz.stopSounds();
  if (window.currentQuiz?.closeQuiz) window.currentQuiz.closeQuiz();
  if (quizId && window.Quiz && window.quizSettings?.apiUrl) {
    window.currentQuiz = new window.Quiz(window.quizSettings.apiUrl, quizId);
  }
};
