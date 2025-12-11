<script setup>
import { ref, onMounted, computed } from 'vue'
import axios from 'axios'

// --- 定義 ---
const API_URL = '/api'
const problems = ref([])
const sessionData = ref(null) 
const loading = ref(true)
const error = ref(null)
const showQuiz = ref(false) 
const lineIsSelected = ref([]) 
const feedbackText = ref('ソースコードから機能の「まとまり」を選択してください。')
const currentChallengeIndex = ref(-1)
const currentPhase = ref('codeOverview') // 最初は全体表示
const currentOrderIndex = ref(0) // correct_requirement_order内での現在位置
const varTraceAnswers = ref({})
const reqDescAnswer = ref('')  // ★ 選択肢形式: 単一の文字列
const shuffledReqDescOptions = ref([])  // ★ シャッフル済み選択肢を保持
const challengesLearned = ref([])
const userGeneratedFunctions = ref([])
const currentFunctionDescription = ref('')
// ★ 1. [追加] Phase 4, Step 2 (問題文作成) 用
// C#版 の回答に相当
const finalProblemAnswers = ref({})
// ★ 1. [追加] Phase 3 (誤り思考) 用
const currentErrorData = ref(null)
const errorTraceAnswers = ref({})

// ★ 1. [追加] Phase 4 (意味理解) 用
// C#版の meaning1_reqListRight.Items に相当
const meaningOrderList = ref([]) 
// C#版の MouseDown での選択に相当
const selectedMeaningIndex = ref(-1) 
// C#版の draggedItem に相当
const draggedItemIndex = ref(-1) 
// ★ 1. [追加] Phase 3, Step 2 (誤り修正) 用
const errorCorrectionAnswers = ref({})
const localLogHistory = ref([]);
const studentId = ref(''); // 学生番号
const showStudentIdInput = ref(false); // 学生番号入力画面の表示フラグ
const pendingProblemId = ref(null); // 学生番号入力待ちの問題ID

// --- メソッド ---

// (fetchProblems, startTestSession, quitQuiz, toggleLineSelection, checkSelection は変更なし)
async function fetchProblems() {
  loading.value = true
  error.value = null
  try {
    const response = await axios.get(`${API_URL}/problems`)
    problems.value = response.data
  } catch (err) {
    error.value = '問題リストの取得に失敗しました: ' + err.message
  } finally {
    loading.value = false
  }
}
// 問題選択時に学生番号入力画面を表示
function selectProblem(problemId) {
  pendingProblemId.value = problemId;
  studentId.value = '';
  showStudentIdInput.value = true;
}

// 学生番号入力後にセッションを開始
async function confirmStudentIdAndStart() {
  if (!studentId.value.trim()) {
    alert("学生番号を入力してください。");
    return;
  }
  showStudentIdInput.value = false;
  await startTestSession(pendingProblemId.value);
}

// 学生番号入力をキャンセル
function cancelStudentIdInput() {
  showStudentIdInput.value = false;
  pendingProblemId.value = null;
  studentId.value = '';
}

async function startTestSession(problemId) {
  loading.value = true
  error.value = null
  sessionData.value = null
  showQuiz.value = false
  try {
    const response = await axios.get(`${API_URL}/create-session/${problemId}`)
    sessionData.value = response.data
    console.log("セッションデータを取得しました:", sessionData.value);
    showQuiz.value = true
    if (sessionData.value.problem_data && sessionData.value.problem_data.code_lines) {
      const numChallenges = sessionData.value.problem_data.challenges.length
      lineIsSelected.value = new Array(sessionData.value.problem_data.code_lines.length).fill(false)
      challengesLearned.value = new Array(numChallenges).fill(false)
      userGeneratedFunctions.value = new Array(numChallenges).fill('')
    } else {
      lineIsSelected.value = []
      challengesLearned.value = []
      userGeneratedFunctions.value = []
    }
    feedbackText.value = 'ソースコードから機能の「まとまり」を選択してください。'
    currentChallengeIndex.value = -1
    currentOrderIndex.value = 0
    currentPhase.value = 'codeOverview' // 最初は全体ソースコード表示

    // セッション開始時に学生番号をログに記録
    LogAction("セッション開始", { student_id: studentId.value });
  } catch (err) {
    console.error("セッションの作成に失敗しました:", err);
    if (err.response) {
      error.value = `セッション作成失敗 (Status: ${err.response.status}): ${err.message}`;
    } else if (err.request) {
      error.value = `ネットワークエラー: ${err.message}`;
    } else {
      error.value = `エラー: ${err.message}`;
    }
  } finally {
    loading.value = false
  }
}
// (quitQuiz を修正)
async function quitQuiz() { // ★ 1. async に変更
  // ★ 追加: 確認ダイアログを表示
  const confirmed = confirm("問題選択画面に戻りますか？\n現在の学習進捗は保存されません。");
  if (!confirmed) {
    return; // キャンセルされた場合は何もしない
  }
  
  // ★ 2. [追加] 戻る前にログを保存
  await saveLogFile(); 
  showQuiz.value = false;
  sessionData.value = null;
  error.value = null;
  currentPhase.value = 'codeOverview';
  currentOrderIndex.value = 0;
  
  // ★ 3. [追加] ローカルログをクリア (saveLogFileが失敗した場合に備えて)
  localLogHistory.value = [];
}
function toggleLineSelection(index) {

  lineIsSelected.value[index] = !lineIsSelected.value[index]
  checkSelection()
}
function checkSelection() {
  const selectedIndices = []
  lineIsSelected.value.forEach((isSelected, index) => {
    if (isSelected) {
      selectedIndices.push(index)
    }
  })
  const challengeIndex = sessionData.value.problem_data.challenges.findIndex(challenge => 
    challenge.correct_group.length === selectedIndices.length &&
    challenge.correct_group.every((val, i) => val === selectedIndices[i])
  )
  currentChallengeIndex.value = challengeIndex
  if (selectedIndices.length === 0) {
    feedbackText.value = 'まとまりを選択してください。'
  } else if (challengeIndex !== -1) {
    if (challengesLearned.value[challengeIndex]) {
      feedbackText.value = 'このまとまりは既に学習済みです．'
      currentChallengeIndex.value = -1 
    } else {
      const challenge = sessionData.value.problem_data.challenges[challengeIndex]
      if (challenge.depends_on == null || challenge.depends_on.every(dep => challengesLearned.value[dep])) {
        feedbackText.value = '正しい選択です。「次の課題へ」進んでください。'
      } else {
        feedbackText.value = '先に学習が必要なまとまりがあります．'
        currentChallengeIndex.value = -1
      }
    }
  } else {
    feedbackText.value = 'まとまりの範囲が正しくありません。'
  }
}

// (currentChallengeData, currentChallengeCodeLines, selectedCodeLines, isLineLearned, goToNextChallenge, submitVarTraceAnswer, reqDescTemplateParts, submitReqDescAnswer, goToFunctionDescription, startErrorPhase は変更なし)
const currentChallengeData = computed(() => {
  if (!sessionData.value || !sessionData.value.problem_data || currentChallengeIndex.value === -1) {
    return null
  }
  return sessionData.value.problem_data.challenges[currentChallengeIndex.value]
})
const currentChallengeCodeLines = computed(() => {
  if (!currentChallengeData.value) return []
  return currentChallengeData.value.correct_group.map(index => sessionData.value.problem_data.code_lines[index])
})
const selectedCodeLines = computed(() => {
  if (!sessionData.value || !sessionData.value.problem_data || !sessionData.value.problem_data.code_lines) {
    return [] 
  }
  return sessionData.value.problem_data.code_lines.filter((_, index) => lineIsSelected.value[index])
})
const isLineLearned = (lineIndex) => {
  if (!sessionData.value || !sessionData.value.problem_data) return false;
  return sessionData.value.problem_data.challenges.some((challenge, i) => 
    challengesLearned.value[i] && challenge.correct_group.includes(lineIndex)
  )
}
// 全体表示から最初のまとまり読解へ進む
function startChallengeSequence() {
  const correctOrder = sessionData.value.problem_data.correct_requirement_order
  if (!correctOrder || correctOrder.length === 0) {
    alert('問題データにcorrect_requirement_orderが定義されていません。')
    return
  }
  currentOrderIndex.value = 0
  const challengeIdx = correctOrder[0]
  currentChallengeIndex.value = challengeIdx

  // 対象のまとまりの行を選択状態にする
  const challenge = sessionData.value.problem_data.challenges[challengeIdx]
  lineIsSelected.value = new Array(sessionData.value.problem_data.code_lines.length).fill(false)
  challenge.correct_group.forEach(lineIdx => {
    lineIsSelected.value[lineIdx] = true
  })

  LogAction(`まとまり読解開始: ${currentOrderIndex.value + 1}番目 (challenge index: ${challengeIdx})`)
  currentPhase.value = 'variableTrace'
  varTraceAnswers.value = {}
}

// 次のまとまりへ進む（correct_requirement_orderの順番に従う）
function goToNextChallengeInOrder() {
  const correctOrder = sessionData.value.problem_data.correct_requirement_order
  const nextOrderIndex = currentOrderIndex.value + 1

  if (nextOrderIndex >= correctOrder.length) {
    // 全てのまとまりを完了
    LogAction("全てのまとまりの学習が完了しました．")
    alert("全てのまとまりの学習が完了しました．\n最終問題（意味理解）に進みます．")
    goToMeaningPhase2()
    return
  }

  currentOrderIndex.value = nextOrderIndex
  const challengeIdx = correctOrder[nextOrderIndex]
  currentChallengeIndex.value = challengeIdx

  // 対象のまとまりの行を選択状態にする
  const challenge = sessionData.value.problem_data.challenges[challengeIdx]
  lineIsSelected.value = new Array(sessionData.value.problem_data.code_lines.length).fill(false)
  challenge.correct_group.forEach(lineIdx => {
    lineIsSelected.value[lineIdx] = true
  })

  LogAction(`まとまり読解開始: ${currentOrderIndex.value + 1}番目 (challenge index: ${challengeIdx})`)
  currentPhase.value = 'variableTrace'
  varTraceAnswers.value = {}
}

function goToNextChallenge() {
  if (currentChallengeIndex.value !== -1) {
    currentPhase.value = 'variableTrace'
    varTraceAnswers.value = {}
  } else {
    alert('正しいまとまりを選択してください。')
  }
}
function submitVarTraceAnswer() {
  const problem = currentChallengeData.value.variable_trace_problem
  const userAnswers = Object.keys(problem.options)
    .sort()
    .map(key => varTraceAnswers.value[key])
  const correctAnswer = problem.correct_answer.slice().sort()
  if (JSON.stringify(userAnswers.sort()) === JSON.stringify(correctAnswer)) {
    LogAction("変数変化問題に正解しました．");
    reqDescAnswer.value = ''  // ★ 選択肢形式: 回答をリセット

    // ★ 選択肢をシャッフルして保持
    const reqDescProblem = currentChallengeData.value.requirement_description_problem
    const originalOptions = reqDescProblem.options["0"] || []
    shuffledReqDescOptions.value = shuffleArray(originalOptions)

    currentPhase.value = 'requirementDescription'
  } else {
    LogAction("変数変化問題に不正解でした．");
    alert("値が違います．もう一度，コードの動きを追ってみましょう．");
  }
}
// ★ シャッフル用のユーティリティ関数（Fisher-Yates）
function shuffleArray(array) {
  const shuffled = [...array]
  for (let i = shuffled.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]]
  }
  return shuffled
}

// ★ 選択肢形式: シャッフル済みの選択肢を返す
const reqDescOptions = computed(() => {
  // シャッフル済み選択肢があればそれを返す
  return shuffledReqDescOptions.value
})
// ★ 選択肢形式: 単一の選択肢と正解を比較
function submitReqDescAnswer() {
  const problem = currentChallengeData.value.requirement_description_problem
  const userAnswer = reqDescAnswer.value

  if (!userAnswer) {
    alert("選択肢を選んでください。");
    return;
  }

  // correct_answer[0]が正解の選択肢テキスト
  const correctAnswer = problem.correct_answer[0]

  if (userAnswer === correctAnswer) {
    LogAction("要求記述問題に正解しました．");
    if (currentChallengeIndex.value === -1) return;
    challengesLearned.value[currentChallengeIndex.value] = true;
    userGeneratedFunctions.value[currentChallengeIndex.value] =
      currentChallengeData.value.requirement_text || '（学習完了）';

    LogAction("このまとまりの学習が完了しました．次のまとまりへ進みます．");
    alert("このまとまりの学習が完了しました．");
    goToNextChallengeInOrder();
  } else {
    // フィードバックなし版: error_scenariosは表示せず、正誤判定のみ行う
    LogAction(`動作理解問題に不正解でした．回答: ${userAnswer}`);
    alert("不正解です．もう一度考えてみましょう．");
  }
}
/*function goToFunctionDescription() {
  LogAction("機能記述フェーズへ");
  currentFunctionDescription.value = '' 
  currentPhase.value = 'functionDescription'; 
}*/
// (startErrorPhase を修正)
function startErrorPhase(errorData) {
  // C#版
  LogAction("誤り思考フェーズへ");
  
  // ★ 2. [追加] C#版 のように、エラーデータを保存
  currentErrorData.value = errorData
  errorTraceAnswers.value = {} // 回答をリセット
  
  // ★ 3. [追加] C#版 のように、フェーズを切り替え
  currentPhase.value = 'errorAnalysis'; 
}

// (submitFunctionDescription を修正)
/*function submitFunctionDescription() {
  LogAction("「このまとまりの学習を完了」ボタンがクリックされました．");
  if (currentChallengeIndex.value === -1) return;
  challengesLearned.value[currentChallengeIndex.value] = true;
  userGeneratedFunctions.value[currentChallengeIndex.value] = currentFunctionDescription.value || '(機能未記述)';
  
  if (challengesLearned.value.every(learned => learned)) {
    LogAction("全てのまとまりの学習が完了しました．");
    alert("全てのまとまりの学習が完了しました．\n意味理解フェーズに進みます．");
    goToMeaningPhase1(); // ★ C#版
  } else {
    LogAction("このまとまりの学習が完了しました．コード選択に戻ります．");
    alert("このまとまりの学習が完了しました．");
    currentPhase.value = 'codeSelection';
  }
}*/

// (goToMeaningPhase1 を修正)
function goToMeaningPhase1() {
  // C#版 (SetupMeaningPhase1_Ordering)
  LogAction("意味理解フェーズ (並び替え) へ");
  
  // ★ 2. [追加] C#版 のリスト初期化
  meaningOrderList.value = sessionData.value.problem_data.challenges.map((challenge, index) => ({
    text: challenge.requirement_text,
    originalIndex: index // C#版の Index
  }));
  
  selectedMeaningIndex.value = -1; // 選択をリセット
  currentPhase.value = 'meaningOrdering';
}

// ★ 3. [新規] Phase 4 (意味理解) のメソッド
// C#版の MouseDown (クリック処理)
function selectMeaningItem(originalIndex) {
  selectedMeaningIndex.value = originalIndex;
}

// C#版の MouseDown/DragDrop (ドラッグ＆ドロップ処理)
function onDragStart(index) {
  draggedItemIndex.value = index;
}
function onDragOver(event) {
  event.preventDefault(); // drop を許可する
}
// ★ 修正点: (event, dropIndex) を受け取る
function onDrop(event, dropIndex) {
  // ★ 修正点: ブラウザの標準動作をキャンセル
  event.preventDefault(); 
  
  if (draggedItemIndex.value === dropIndex) return;
  
  // 配列からドラッグしたアイテムを削除
  const itemToMove = meaningOrderList.value.splice(draggedItemIndex.value, 1)[0];
  // ドロップした位置にアイテムを挿入
  meaningOrderList.value.splice(dropIndex, 0, itemToMove);
  
  draggedItemIndex.value = -1; // リセット
}

// C#版の btnNext.Click (回答判定)
function submitMeaningOrdering() {
  LogAction("「次の課題へ」(要求並び替え)ボタンがクリックされました．");
  
  // C#版
  const currentOrder = meaningOrderList.value.map(item => item.originalIndex);
  const correctOrder = sessionData.value.problem_data.correct_requirement_order;

  // C#版
  if (correctOrder && JSON.stringify(currentOrder) === JSON.stringify(correctOrder)) {
    LogAction("要求の並び替えに正解しました．");
    alert("正解です！次のステップに進みます。");
    goToMeaningPhase2(); // C#版
  } else {
    LogAction("要求の並び替えに不正解でした．");
    alert("要求の順序が正しくありません．"); // C#版
  }
}

// ★ 4. [新規] スタブ (ダミー) 関数
// (goToMeaningPhase2 を修正)
// goToMeaningPhase2 関数を以下のように修正

function goToMeaningPhase2() {
  LogAction("意味理解フェーズ (問題文作成) へ");
  
  // ★ 追加: 並び替えフェーズを飛ばすため、ここでリストを「正解順」で作成しておく
  // correct_requirement_order (正解のインデックス配列) を元にリストを作成
  if (sessionData.value && sessionData.value.problem_data) {
    const correctOrder = sessionData.value.problem_data.correct_requirement_order;
    const challenges = sessionData.value.problem_data.challenges;
    
    // 正解順に並べたリストを生成
    meaningOrderList.value = correctOrder.map(index => ({
      text: challenges[index].requirement_text,
      originalIndex: index
    }));
  }

  // 以下は元のまま
  finalProblemAnswers.value = {}
  selectedMeaningIndex.value = -1;
  currentPhase.value = 'meaningCreation';
}
// ★ 9. [追加] 選択を一括解除するメソッド
function clearSelection() {
  // lineIsSelected 配列をすべて false で埋め直す
  if (sessionData.value.problem_data && sessionData.value.problem_data.code_lines) {
    lineIsSelected.value = new Array(sessionData.value.problem_data.code_lines.length).fill(false)
  } else {
    lineIsSelected.value = []
  }
  
  // 関連する state (feedbackText, currentChallengeIndex) を
  // 更新するために checkSelection() を呼び出す。
  checkSelection();
}
// (LogAction, onMounted は変更なし)
// (LogAction を API 呼び出し関数に修正)
// (LogAction をローカル配列への保存に変更)
function LogAction(action, details = null) {
  // 1. セッションが開始されていなければ何もしない
  if (!sessionData.value || !sessionData.value.session) {
    console.warn("LogAction called without an active session.");
    return;
  }

  // 学生番号を含めたdetailsを作成
  const enrichedDetails = {
    ...(details || {}),
    student_id: studentId.value
  };

  const logData = {
    session_id: sessionData.value.session.id,
    action: action,     // ★ C#版の `action`
    details: enrichedDetails,   // ★ 学生番号を含めたdetails
    timestamp: new Date().toISOString() // ★ タイムスタンプ
  };

  // 2. 開発用にコンソールにも出す
  console.log(`[LOG LOCAL]`, logData);

  // 3. ★ API送信の代わりに、ローカルの配列に溜め込む
  localLogHistory.value.push(logData);
}
// ★ 4. [新規] 「回答する」 (Phase 3, Step 1: 誤り分析)
// C#版の btnNext.Click に相当
function submitErrorAnalysisAnswer() {
  const problem = currentErrorData.value.variable_trace_problem
  
  // C#版 と同様に、ユーザーの回答をリスト化
  const userAnswers = Object.keys(problem.options)
    .sort() 
    .map(key => errorTraceAnswers.value[key])
  
  const correctAnswer = problem.correct_answer.slice().sort()
  
  // C#版
  if (JSON.stringify(userAnswers.sort()) === JSON.stringify(correctAnswer)) {
    LogAction("誤りコードの動作理解に正解しました．");
    // C#版
    alert("正解です．誤ったコードの動きを理解できましたね．\n次に，このコードを正しく修正しましょう．");
    goToErrorCorrection(); // 次のステップへ
  } else {
    // C#版
    LogAction("誤りコードの動作理解に不正解でした．");
    alert("値が違います．もう一度，誤ったコードの動きをよく考えてみましょう．");
  }
}

// ★ 5. [新規] スタブ (ダミー) 関数
// (goToErrorCorrection を修正)
function goToErrorCorrection() {
  // C#版
  LogAction("誤り修正フェーズへ");
  
  // ★ 2. [追加] C#版 の回答をリセット
  errorCorrectionAnswers.value = {}
  currentPhase.value = 'errorCorrection';
}
// ★ 3. [新規] C#版 のロジック (誤り修正のテンプレート解析)
const errorCorrectionTemplateParts = computed(() => {
  if (currentPhase.value !== 'errorCorrection' || !currentErrorData.value) {
    return []
  }
  const problem = currentErrorData.value.correction_challenge
  if (!problem || !problem.template) return []
  
  const parts = []
  const regex = /({(\d+)})/g
  let lastIndex = 0
  let match

  while ((match = regex.exec(problem.template)) !== null) {
    if (match.index > lastIndex) {
      parts.push({
        type: 'text',
        content: problem.template.substring(lastIndex, match.index)
      })
    }
    const key = match[2]
    parts.push({
      type: 'option',
      key: key,
      options: problem.options[key]
    })
    lastIndex = regex.lastIndex
  }
  if (lastIndex < problem.template.length) {
    parts.push({
      type: 'text',
      content: problem.template.substring(lastIndex)
    })
  }
  return parts
})

// ★ 4. [新規] C#版 のロジック (誤り修正の回答判定)
function submitErrorCorrectionAnswer() {
  LogAction("「修正完了」ボタンがクリックされました．");
  const problem = currentErrorData.value.correction_challenge

  // C#版
  const userAnswers = Object.keys(problem.options)
    .sort()
    .map(key => errorCorrectionAnswers.value[key])
    
  if (userAnswers.includes(undefined) || userAnswers.includes(null)) {
    alert("すべての空欄を埋めてください。");
    return;
  }
  
  const correctAnswer = problem.correct_answer
  
  // C#版
  if (JSON.stringify(userAnswers) === JSON.stringify(correctAnswer)) {
    LogAction("コードの修正に正解しました．");
    // C#版
    alert("正しく修正できました．\nこのまとまりの学習に戻ります．");

    // C#版 要求記述問題に再挑戦
    currentErrorData.value = null
    reqDescAnswer.value = ''  // ★ 回答をリセット

    // ★ 選択肢を再シャッフル
    const reqDescProblem = currentChallengeData.value.requirement_description_problem
    const originalOptions = reqDescProblem.options["0"] || []
    shuffledReqDescOptions.value = shuffleArray(originalOptions)

    currentPhase.value = 'requirementDescription';
  } else {
    LogAction("コードの修正に不正解でした．");
    // C#版
    alert("修正が正しくありません．誤っている箇所をもう一度確認しましょう．");
  }
}

// ★ 2. [新規] ログをファイルとしてサーバーに一括保存する (非同期版)
async function saveLogFile() {
  if (localLogHistory.value.length === 0) return; // 保存するログがない

  const logData = {
    session_id: sessionData.value.session.id,
    logs: localLogHistory.value
  };

  try {
    // ★ 新しいAPIエンドポイント /api/save-log-file を呼び出す
    await axios.post(`${API_URL}/log-action`, logData);

    // 保存に成功したらローカルのログをクリア
    localLogHistory.value = [];
    
  } catch (err) {
    console.error("Failed to save log file to backend:", err);
    alert("saveLogFile()がエラーでした．挙手してください．");

    // (エラーが起きてもローカルには残しておく)
  }
}

// ★ 3. [新規] ページ終了時に Beacon でログを送信 (リロード/タブ閉じ用)
// C#版の FormClosing に相当
function sendLogBeacon() {
  if (localLogHistory.value.length === 0) return;

  const logData = {
    session_id: sessionData.value.session.id,
    logs: localLogHistory.value
  };
  
  // sendBeacon は非同期 (await) を待てないため、
  // BLOB としてデータを「送りっぱなし」にする
  const blob = new Blob([JSON.stringify(logData)], { type: 'application/json' });
  
  navigator.sendBeacon(`${API_URL}/log-action`, blob);
  
  localLogHistory.value = [];
}
// (onMounted を修正)
onMounted(() => {
  fetchProblems();
  
  // ★ [追加] ページリロード/クローズ時に sendLogBeacon を呼び出す
  window.addEventListener('beforeunload', sendLogBeacon);
})
// ★ 3. [新規] C#版 のロジック (最終問題のテンプレート解析)
const finalProblemTemplateParts = computed(() => {
  if (currentPhase.value !== 'meaningCreation' || !sessionData.value.problem_data) {
    return []
  }
  const problem = sessionData.value.problem_data.final_problem_statement
  if (!problem || !problem.template) return [] // 安全装置
  
  const parts = []
  const regex = /({(\d+)})/g
  let lastIndex = 0
  let match

  while ((match = regex.exec(problem.template)) !== null) {
    if (match.index > lastIndex) {
      parts.push({
        type: 'text',
        content: problem.template.substring(lastIndex, match.index)
      })
    }
    const key = match[2]
    parts.push({
      type: 'option',
      key: key,
      options: problem.options[key]
    })
    lastIndex = regex.lastIndex
  }
  if (lastIndex < problem.template.length) {
    parts.push({
      type: 'text',
      content: problem.template.substring(lastIndex)
    })
  }
  return parts
})

// ★ 4. [新規] C#版 のロジック (最終問題の回答判定)
// (submitMeaningCreation を修正)
async function submitMeaningCreation() { // ★ 1. async に変更
  LogAction("「回答する」(問題文作成)ボタンがクリックされました．");
  const problem = sessionData.value.problem_data.final_problem_statement

  const userAnswers = Object.keys(problem.options)
    .sort()
    .map(key => finalProblemAnswers.value[key])
    
  if (userAnswers.includes(undefined) || userAnswers.includes(null)) {
    alert("すべての空欄を埋めてください。");
    return;
  }
  
  const correctAnswer = problem.correct_answer
  
  if (JSON.stringify(userAnswers) === JSON.stringify(correctAnswer)) {
    // ★ 2. [変更] 最後のログを記録
    LogAction("submit_meaning_creation", { answer: userAnswers, correct: true }); 
    alert("正解です．学習が完了しました．\n問題選択画面に戻ります．");
    
    // ★ 3. [変更] quitQuiz() を呼ぶことで、ログ保存と画面遷移を両方行う
    await quitQuiz(); // (quitQuiz が saveLogFile を呼び出す)
  } else {
    // ★ 4. [変更] 最後のログを記録
    LogAction("submit_meaning_creation", { answer: userAnswers, correct: false });
    alert("問題文が正しくありません．");
  }
}
</script>

<template>
  <header>
    <h1>学習支援システム</h1>
  </header>

  <main>
    <div class="card">
      
      <div v-if="!showQuiz && !showStudentIdInput">
        <h2>問題一覧</h2>
        <div v-if="loading && !problems.length">ローディング中...</div>
        <div v-if="error && !showQuiz" class="error">{{ error }}</div>
        <ul class="problem-list">
          <li v-for="problem in problems" :key="problem.id">
            <button @click="selectProblem(problem.id)" :disabled="loading">
              {{ problem.title }} ({{ problem.problem_json_file }})
            </button>
          </li>
        </ul>
      </div>

      <div v-else-if="showStudentIdInput" class="student-id-form">
        <h2>学生番号を入力してください</h2>
        <p>学習を開始する前に、学生番号を入力してください。</p>
        <div class="input-group">
          <label for="student-id">学生番号:</label>
          <input
            type="text"
            id="student-id"
            v-model="studentId"
            placeholder="例: 12345678"
            @keyup.enter="confirmStudentIdAndStart"
          />
        </div>
        <div class="button-group">
          <button class="back-button" @click="cancelStudentIdInput">キャンセル</button>
          <button class="next-button" @click="confirmStudentIdAndStart" :disabled="loading">
            学習を開始
          </button>
        </div>
      </div>

      <div v-else-if="showQuiz && sessionData && sessionData.problem_data">
      
       <div class="quiz-header">
          <h2>{{ sessionData.problem_data.title }}</h2>
          <div class="header-right-group">
            <p class="session-id-display" v-if="sessionData && sessionData.session">
              セッションID: <strong>{{ sessionData.session.id }}</strong>
            </p>
            <button @click="quitQuiz">問題選択に戻る</button>
          </div>
          </div>

        <div class="phase-container" v-if="currentPhase === 'codeOverview'">
          <h3>ソースコード全体表示</h3>
          <p>以下のプログラム全体を確認してください。「学習を開始」ボタンを押すと、順番にまとまりを読解していきます。</p>
          <div class="phase1-layout">
            <div class="panel code-panel full-width">
              <strong>ソースコード</strong>
              <ul class="code-listbox">
                <li
                  v-for="(line, index) in sessionData.problem_data.code_lines"
                  :key="index"
                >
                  <span class="line-number">{{ index }}</span>
                  <pre>{{ line }}</pre>
                </li>
              </ul>
            </div>
          </div>
          <div class="button-group" style="margin-top: 1rem;">
            <button class="next-button" @click="startChallengeSequence">
              学習を開始
            </button>
          </div>
        </div>

        <div class="phase-container" v-else-if="currentPhase === 'variableTrace' && currentChallengeData">
          <h3>動作観察ステップ（{{ currentOrderIndex + 1 }} / {{ sessionData.problem_data.correct_requirement_order.length }}）</h3>
          <p>{{ currentChallengeData.variable_trace_problem.question_text }}</p>
          <div class="phase2-layout">
            <div class="panel code-panel">
              <strong>全体のソースコード（対象まとまりをハイライト）</strong>
              <ul class="code-listbox">
                <li
                  v-for="(line, index) in sessionData.problem_data.code_lines"
                  :key="index"
                  :class="{
                    'selected': lineIsSelected[index],
                    'is-learned': isLineLearned(index) && !lineIsSelected[index]
                  }"
                >
                  <span class="line-number">{{ index }}</span>
                  <pre>{{ line }}</pre>
                </li>
              </ul>
            </div>
            <div class="panel selection-panel">
              <div class="quiz-question">
                <strong>変数の初期状態:</strong>
                <p>{{ JSON.stringify(currentChallengeData.variable_trace_problem.initial_variables) }}</p>
              </div>
              <div class="quiz-options">
                <strong>回答:</strong>
                <div 
                  v-for="(options, key) in currentChallengeData.variable_trace_problem.options" 
                  :key="key"
                  class="option-group"
                >
                  <label>{{ key }} の値:</label>
                  <select v-model="varTraceAnswers[key]">
                    <option disabled value="">選択してください</option>
                    <option v-for="optionValue in options" :key="optionValue" :value="optionValue">
                      {{ optionValue }}
                    </option>
                  </select>
                </div>
              </div>
              <div class="button-group">
                <button class="next-button" @click="submitVarTraceAnswer">
                  回答する
                </button>
              </div>
            </div>
          </div>
        </div>
        
        <div class="phase-container" v-else-if="currentPhase === 'requirementDescription' && currentChallengeData">
          <h3>動作理解ステップ（{{ currentOrderIndex + 1 }} / {{ sessionData.problem_data.correct_requirement_order.length }}）</h3>
          <p>{{ currentChallengeData.requirement_description_problem.template }}</p>
          <div class="phase2-layout">
            <div class="panel code-panel">
              <strong>全体のソースコード（対象まとまりをハイライト）</strong>
              <ul class="code-listbox">
                <li
                  v-for="(line, index) in sessionData.problem_data.code_lines"
                  :key="index"
                  :class="{
                    'selected': lineIsSelected[index],
                    'is-learned': isLineLearned(index) && !lineIsSelected[index]
                  }"
                >
                  <span class="line-number">{{ index }}</span>
                  <pre>{{ line }}</pre>
                </li>
              </ul>
            </div>
            <div class="panel selection-panel">
              <strong>選択肢:</strong>
              <div class="req-desc-options">
                <label 
                  v-for="(option, index) in reqDescOptions" 
                  :key="index"
                  class="req-desc-option-item"
                  :class="{ 'selected': reqDescAnswer === option }"
                >
                  <input 
                    type="radio" 
                    name="reqDescOption" 
                    :value="option" 
                    v-model="reqDescAnswer"
                  />
                  <span>{{ option }}</span>
                </label>
              </div>
              <div class="button-group">
                <button class="back-button" @click="currentPhase = 'variableTrace'">
                  前のステップに戻る
                </button>
                <button class="next-button" @click="submitReqDescAnswer">
                  回答する
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="phase-container error-phase" v-else-if="currentPhase === 'errorAnalysis' && currentErrorData">
          <h3>誤り動作観察ステップ</h3>
          <p>{{ currentErrorData.title }}</p>
          
          <div class="phase2-layout">
            
            <div class="panel code-panel">
              <strong>誤った動作理解に基づいたコード</strong>
              <ul class="code-listbox">
                <li v-for="(line, index) in currentErrorData.code_lines" :key="index">
                  <pre>{{ line }}</pre>
                </li>
              </ul>
            </div>

            <div class="panel selection-panel">
              <div class="quiz-question">
                <strong>変数の初期状態:</strong>
                <p>{{ JSON.stringify(currentErrorData.variable_trace_problem.initial_variables) }}</p>
              </div>
              <p>{{ currentErrorData.variable_trace_problem.question_text }}</p>

              <div class="quiz-options">
                <strong>回答:</strong>
                <div 
                  v-for="(options, key) in currentErrorData.variable_trace_problem.options" 
                  :key="key"
                  class="option-group"
                >
                  <label>{{ key }} の値:</label>
                  <select v-model="errorTraceAnswers[key]">
                    <option disabled value="">選択してください</option>
                    <option v-for="optionValue in options" :key="optionValue" :value="optionValue">
                      {{ optionValue }}
                    </option>
                  </select>
                </div>
              </div>
              <div class="button-group">
                <button class="next-button" @click="submitErrorAnalysisAnswer">
                  コードを修正する
                </button>
              </div>
            </div>
            
          </div>
        </div>

        <div class="phase-container" v-else-if="currentPhase === 'meaningCreation'">
          <h3>意味理解ステップ</h3>
          <p>プログラム全体の意味を記述(選択)してください．</p>
          
          <div class="phase4-layout">
            
            <div class="panel meaning-detail-panel">
              <strong>実行が完了した順番に並んだ動作</strong>
              <div class="meaning-list-wrapper">
              <ul class="meaning-order-list static-list">
                <li 
                    v-for="item in meaningOrderList" 
                    :key="item.originalIndex"
                    :class="{ 'selected': selectedMeaningIndex === item.originalIndex }"
                    @click="selectMeaningItem(item.originalIndex)"
                  >
                  {{ item.text }}
                </li>
              </ul>
              </div>
	              <div class="meaning-code-container">
                  <strong>該当のソースコード</strong>
                  <div v-if="selectedMeaningIndex === -1" class="placeholder">
                    上のリストから動作を選択してください。
                  </div>
                  <ul v-else class="code-listbox meaning-code-display full-height">
                    <li 
                      v-for="(line, index) in sessionData.problem_data.challenges.find((c, i) => i === selectedMeaningIndex)?.correct_group.map(i => sessionData.problem_data.code_lines[i]) || []" 
                      :key="index"
                    >
                      <pre>{{ line }}</pre>
                    </li>
                </ul>
              </div>
            </div>
            <div class="panel meaning-order-panel">
              <strong>最終問題</strong>
              <div class="req-desc-template">
                <template v-for="(part, index) in finalProblemTemplateParts" :key="index">
                  <span v-if="part.type === 'text'">{{ part.content }}</span>
                  <select v-else-if="part.type === 'option'" v-model="finalProblemAnswers[part.key]">
                    <option disabled value="">{...}</option>
                    <option v-for="optionValue in part.options" :key="optionValue" :value="optionValue">
                      {{ optionValue }}
                    </option>
                  </select>
                </template>
              </div>
              <div class="button-group">
              	<button class="next-button" @click="submitMeaningCreation">
                回答する (学習完了)
              	</button>
	      </div>
            </div>  
          </div>
        </div>
          <div class="phase-container error-phase" v-else-if="currentPhase === 'errorCorrection' && currentErrorData">
          <h3>誤り修正ステップ</h3>
          <p>この誤ったコードを，本来の動作通りに正しく動作するように修正してください．</p>
          
          <div class="phase2-layout">
            
            <div class="panel code-panel">
              <strong>誤った動作理解に基づいたコード</strong>
              <ul class="code-listbox">
                <li 
                  v-for="(line, index) in currentErrorData.code_lines" 
                  :key="index"
                  :class="{ 'highlight-error': index === currentErrorData.correction_challenge.editable_line_index }"
                >
                  <pre>{{ line }}</pre>
                </li>
              </ul>
            </div>

            <div class="panel selection-panel">
              <strong>修正エディタ</strong>
              <div class="req-desc-template">
                <template v-for="(part, index) in errorCorrectionTemplateParts" :key="index">
                  <span v-if="part.type === 'text'">{{ part.content }}</span>
                  <select v-else-if="part.type === 'option'" v-model="errorCorrectionAnswers[part.key]">
                    <option disabled value="">{...}</option>
                    <option v-for="optionValue in part.options" :key="optionValue" :value="optionValue">
                      {{ optionValue }}
                    </option>
                  </select>
                </template>
              </div>
              <div class="button-group">
                <button class="next-button" @click="submitErrorCorrectionAnswer">
                  修正完了
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
      
      <div v-else-if="showQuiz && !sessionData.problem_data">
        <p>問題データを読み込んでいます...</p>
      </div>

    </div>
  </main>
</template>

<style scoped>
/* --- 全体レイアウト --- */
header {
  background-color: #f4f4f4;
  padding: 1rem;
  text-align: center;
}
main {
  padding: 1rem;
}
.card {
  border: 1px solid #ccc;
  border-radius: 8px;
  padding: 1rem;
}
.error {
  color: red;
  font-weight: bold;
}

/* --- 問題リスト (変更なし) --- */
.problem-list {
  list-style: none;
  padding: 0;
}
.problem-list li {
  margin-bottom: 0.5rem;
}
.problem-list button {
  width: 100%;
  padding: 0.5rem;
  font-size: 1rem;
  text-align: left;
  border: 1px solid #ccc;
  background: #f9f9f9;
  cursor: pointer;
}
.problem-list button:hover {
  background: #eee;
}

/* --- 学習画面のスタイル --- */
pre {
  white-space: pre-wrap;
  word-wrap: break-word;
}

/* --- 共通ヘッダー --- */
.quiz-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-bottom: 1px solid #eee;
  padding-bottom: 1rem;
  margin-bottom: 1rem;
}
.quiz-header h2 {
  margin: 0;
  font-size: 1.25rem;
}
.header-right-group {
  display: flex;
  align-items: center; /* 垂直方向の中央揃え */
  gap: 10px; /* 要素間に少しスペースを開ける */
}

/* --- 各フェーズ共通 --- */
.phase-container h3 {
  color: #0056b3;
  border-bottom: 2px solid #0056b3;
  padding-bottom: 5px;
}
.phase-container p {
  background: #f4f4f4;
  padding: 0.5rem;
  border-radius: 4px;
}

/* --- 2ペインレイアウト (Phase1, Phase2共通) --- */
.phase1-layout, .phase2-layout {
  display: flex;
  gap: 1rem;
  height: 500px; 
}
.panel {
  flex: 1;
  border: 1px solid #ccc;
  border-radius: 4px;
  padding: 0.5rem;
  display: flex;
  flex-direction: column;
  overflow-y: auto;
}

/* --- 左: コードパネル --- */
.code-panel {
  flex-basis: 60%;
}
.code-panel.full-width {
  flex-basis: 100%;
}
.code-listbox {
  list-style: none;
  padding: 0;
  margin: 0.5rem 0 0 0;
  border: 1px solid #ddd;
  overflow-y: auto; 
  flex-grow: 1; 
}
.code-listbox li {
  display: flex;
  font-family: 'Consolas', monospace;
  font-size: 0.9rem;
  cursor: pointer;
  border-bottom: 1px solid #f0f0f0;
}
.code-listbox li:hover {
  background-color: #f5f5f5;
}
.code-listbox li.selected {
  background-color: #f0f8ff; /* LightSkyBlue に近い色 */
}
.line-number {
  padding: 0.25rem 0.5rem;
  background-color: #eee;
  color: #888;
  user-select: none; 
  min-width: 2.5em; 
  text-align: right;
}
.code-listbox pre {
  margin: 0;
  padding: 0.25rem 0.5rem;
}

/* --- 右: 選択/クイズ パネル --- */
.selection-panel {
  flex-basis: 40%;
}
.selected-code-display {
  list-style: none;
  padding: 0.5rem;
  margin: 0.5rem 0 0 0;
  border: 1px solid #ddd;
  height: 200px; 
  overflow-y: auto;
  background: #fdfdfd;
}
.selected-code-display pre {
  margin: 0;
  font-family: 'Consolas', monospace;
  font-size: 0.9rem;
}
.selected-code-display .placeholder {
  color: #999;
}

.feedback-box {
  padding: 0.5rem;
  margin: 0.5rem 0 0 0;
  border: 1px solid #ddd;
  height: 100px; 
  background: #fdfdfd;
}

/* --- Phase 2 (変数変化) の固有スタイル --- */
.quiz-question {
  margin-bottom: 1rem;
}
.quiz-question p {
  background: #fff;
  font-family: 'Consolas', monospace;
  font-weight: bold;
}
.quiz-options .option-group {
  margin-bottom: 0.5rem;
}
.quiz-options label {
  display: inline-block;
  width: 80px;
  font-weight: bold;
}
.quiz-options select {
  padding: 5px;
  font-size: 1rem;
}

/* --- Phase 2 (要求記述) の固有スタイル --- */
/* ★ 選択肢形式: ラジオボタンリストのスタイル */
.req-desc-options {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin: 0.5rem 0;
  padding: 0.5rem;
  border: 1px solid #ddd;
  background: #fdfdfd;
  max-height: 300px;
  overflow-y: auto;
}
.req-desc-option-item {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  padding: 0.75rem;
  border: 1px solid #e0e0e0;
  border-radius: 4px;
  cursor: pointer;
  transition: background-color 0.2s, border-color 0.2s;
}
.req-desc-option-item:hover {
  background-color: #f5f5f5;
  border-color: #ccc;
}
.req-desc-option-item.selected {
  background-color: #e3f2fd;
  border-color: #2196f3;
}
.req-desc-option-item input[type="radio"] {
  margin-top: 0.2rem;
  flex-shrink: 0;
}
.req-desc-option-item span {
  line-height: 1.4;
}

/* 旧形式（虫食い）のスタイルは残しておく */
.req-desc-template {
  padding: 0.5rem;
  margin: 0.5rem 0 0 0;
  border: 1px solid #ddd;
  background: #fdfdfd;
  font-size: 1.1rem;
  line-height: 2.0; 
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
}
.req-desc-template select {
  font-size: 1rem;
  padding: 3px;
  margin: 0 5px;
}

/* --- Phase 2 (機能記述) の固有スタイル --- */
.function-desc-layout textarea {
  width: 100%;
  font-size: 1rem;
  padding: 0.5rem;
  border: 1px solid #ccc;
  border-radius: 4px;
  margin-top: 1rem;
  box-sizing: border-box; /* paddingを含めてwidth 100%にする */
}

/* --- ★ 修正点: 共通ボタン/ボタングループ --- */
.next-button {
  padding: 0.75rem;
  font-size: 1rem;
  background-color: #007bff;
  color: white;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  flex-grow: 1; /* ボタングループ内でスペースを分け合う */
}
.next-button:hover {
  background-color: #0056b3;
}
.next-button:disabled {
  background-color: #ccc;
  cursor: not-allowed;
}
/* ★ 修正点: 学習済みスタイル */
.code-listbox li.is-learned {
  background-color: #e8f5e9; /* ライトグリーン */
  color: #555;
  cursor: not-allowed;
}
/* (text-decoration: line-through の pre スタイルは削除) */

.clear-button {
  padding: 0.75rem;
  font-size: 1rem;
  background-color: #6c757d; /* グレー */
  color: white;
  border: none;
  border-radius: 4px;
  cursor: pointer;
}
.clear-button:hover {
  background-color: #5a6268;
}
/* --- Phase 4 (意味理解) の固有スタイル --- */
.phase4-layout {
  display: flex;
  gap: 1rem;
  height: 500px; 
}
.meaning-detail-panel {
  flex-basis: 40%;
  display: flex;        /* ★ 追加 */
  flex-direction: column; /* ★ 追加 */
  overflow: hidden;     /* ★ 追加 */
}
.meaning-order-panel {
  flex-basis: 60%;
}

.meaning-detail-panel .placeholder {
  margin-top: 1rem;
  color: #888;
}

.meaning-detail-panel .feedback-box {
  height: 100px;
  overflow-y: auto;
}

.meaning-code-display {
  margin-top: 0.5rem;
  height: auto;        /* ★ 固定高さを解除 */
  flex: 1;             /* ★ 残りのスペースをすべて使う */
  min-height: 0;       /* ★ Flexアイテムの縮小を許可 */
  overflow-y: auto;    /* ★ 中身が多い場合はスクロール */
  border: 1px solid #ddd; /* 見やすさのため枠線を追加推奨 */
}
.meaning-code-display li {
  cursor: default; /* クリック不可 */
}
.meaning-code-display li:hover {
  background-color: transparent;
}
.meaning-code-display pre {
  margin: 0;
  padding: 0.25rem 0.5rem;
}
.meaning-list-wrapper {
  flex: 1; /* パネルの上半分を占有 */
  min-height: 0; /* Flexアイテムの縮小を許可 */
  margin-top: 0.5rem;
  border: 1px solid #ddd; /* リスト全体を囲む枠線 */
  display: flex;
  flex-direction: column; /* 内部の ul を制御するため */
}

.meaning-order-list {
  list-style: none;
  padding: 0;
  margin: 0; /* 親要素の枠線に合わせるためマージンをリセット */
  flex-grow: 1; /* wrapper 内の残りの高さを埋める */
  overflow-y: auto; /* 長すぎる場合にスクロールを有効にする */
}
.meaning-order-list li {
  padding: 0.5rem;
  border-bottom: 1px solid #eee;
  cursor: grab;
  background: white;
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.meaning-order-list li:hover {
  background: #f9f9f9;
}
.meaning-order-list li.selected {
  background: #f0f8ff; /* 選択色 */
  border-left: 4px solid #007bff;
}
.meaning-order-list li span {
  color: #aaa;
  user-select: none;
}
/* --- Phase 4 (問題文作成) の固有スタイル --- */
/* 左パネルを Flex コンテナにして上下分割しやすくする */
.meaning-creation-left-panel {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  overflow: hidden; /* パネル自体はスクロールさせず、子要素でスクロール */
}

/* 上半分: リストエリア */
.meaning-list-container {
  flex: 1; /* 高さの半分を占有 */
  display: flex;
  flex-direction: column;
  min-height: 0; /* Flexアイテムの縮小用 */
  border-bottom: 1px solid #eee;
  padding-bottom: 0.5rem;
}

/* リスト自体のスクロール設定 */
.meaning-order-list.static-list.selectable-list {
  overflow-y: auto;
  flex-grow: 1;
  cursor: pointer; /* クリックできることを示す */
}

/* 選択された項目のスタイル (既存の .selected を利用するが、static-list の上書きが必要) */
.static-list li.selected {
  background: #f0f8ff; /* Phase4 前半と同じ選択色 */
  border-left: 4px solid #007bff;
}

/* リスト項目のホバー効果 */
.selectable-list li:hover {
  background-color: #f5f5f5;
}

/* 下半分: コードエリア */
.meaning-code-container {
  /* 既存のスタイル */
  margin-top: 1rem; /* リストエリアとの間にスペース */
  flex: 1; /* パネルの下半分を占有 */
  display: flex;
  flex-direction: column;
  min-height: 0;
}

/* コード表示部分のスクロール設定 */
.meaning-code-display.full-height {
  height: auto; /* 固定高さを解除 */
  flex-grow: 1; /* 残りの高さを埋める */
  overflow-y: auto; /* スクロールバーを表示 */
  border: 1px solid #ddd;
}

/* プレースホルダーの配置調整 */
.meaning-code-container .placeholder {
  padding: 1rem;
  color: #999;
  text-align: center;
  background: #f9f9f9;
  flex-grow: 1;
}
/* --- Phase 3 (誤り思考) の固有スタイル --- */
.error-phase h3 {
  color: #d32f2f; /* 赤色 */
  border-bottom-color: #d32f2f;
}
.error-phase p {
  background: #ffebee; /* 薄い赤色 */
  border: 1px solid #d32f2f;
}
/* --- Phase 3 (誤り修正) の固有スタイル --- */
.code-listbox li.highlight-error {
  background-color: #fffde7; /* Yellow */
  border: 1px dashed #fbc02d;
}
/* --- ボタングループ（戻る/進む） --- */
.button-group {
  display: flex;
  gap: 0.5rem;
  margin-top: 1rem;
}
.back-button {
  padding: 0.75rem;
  font-size: 1rem;
  background-color: #6c757d; /* グレー */
  color: white;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  flex-grow: 1; /* スペースを分け合う */
}
.back-button:hover {
  background-color: #5a6268;
}
.session-id-display {
  /* quiz-header の display: flex の中で中央に配置 */
  background: #fff;
  padding: 0.25rem 0.75rem;
  border: 1px dashed #007bff;
  border-radius: 4px;
  font-size: 0.9rem;
  color: #333;
  margin: 0; /* ボタンとタイトルの間にスペースを確保 */
}

/* --- 学生番号入力フォーム --- */
.student-id-form {
  max-width: 400px;
  margin: 0 auto;
  text-align: center;
}
.student-id-form h2 {
  color: #0056b3;
  margin-bottom: 1rem;
}
.student-id-form p {
  color: #666;
  margin-bottom: 1.5rem;
}
.student-id-form .input-group {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.5rem;
  margin-bottom: 1.5rem;
}
.student-id-form .input-group label {
  font-weight: bold;
  font-size: 1rem;
}
.student-id-form .input-group input {
  width: 100%;
  padding: 0.75rem;
  font-size: 1.1rem;
  border: 2px solid #ccc;
  border-radius: 4px;
  box-sizing: border-box;
}
.student-id-form .input-group input:focus {
  border-color: #007bff;
  outline: none;
}
.student-id-form .button-group {
  justify-content: center;
}
</style>