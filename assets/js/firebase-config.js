// Firebase Configuration (v10 JS Modular SDK)

import { getApp, getApps, initializeApp } from "https://www.gstatic.com/firebasejs/10.7.1/firebase-app.js";

import {
    getAuth,
    onAuthStateChanged as firebaseOnAuthStateChanged,
    signInWithEmailAndPassword,
    createUserWithEmailAndPassword,
    signOut,
    sendPasswordResetEmail,
    sendEmailVerification,
    verifyPasswordResetCode,
    confirmPasswordReset
} from "https://www.gstatic.com/firebasejs/10.7.1/firebase-auth.js";
import { clearPhpSession, syncPhpSession } from './php-session.js';
import './site-notice.js?v=2';

import {
    getFirestore,
    doc,
    getDoc,
    setDoc,
    updateDoc,
    deleteDoc,
    collection,
    addDoc,
    query,
    where,
    getDocs,
    onSnapshot,
    runTransaction,
    writeBatch,
    arrayUnion,
    serverTimestamp,
    orderBy,
    limit
} from "https://www.gstatic.com/firebasejs/10.7.1/firebase-firestore.js";


const firebaseConfig = {
    apiKey: "AIzaSyCtl2DZRo8144tsUfkHPo3ixSN3LMKP8_I",
    authDomain: "book-my-ticket-35ee6.firebaseapp.com",
    projectId: "book-my-ticket-35ee6",
    storageBucket: "book-my-ticket-35ee6.firebasestorage.app",
    messagingSenderId: "328788774788",
    appId: "1:328788774788:web:2ec5aacaad34a473d397d1",
    measurementId: "G-LTR3600WS2"
};


const app = getApps().length ? getApp() : initializeApp(firebaseConfig);

const auth = getAuth(app);

const db = getFirestore(app);

function onAuthStateChanged(authInstance, observerOrNext, error, completed) {
    const next = typeof observerOrNext === 'function'
        ? observerOrNext
        : observerOrNext.next.bind(observerOrNext);

    return firebaseOnAuthStateChanged(authInstance, (user) => {
        void (async () => {
            try {
                if (user && user.emailVerified) {
                    await syncPhpSession(user);
                } else {
                    await clearPhpSession();
                }
            } catch (sessionError) {
                console.error('Unable to synchronize the PHP session:', sessionError);
                window.dispatchEvent(new CustomEvent('bmt:php-session-error'));
            }

            next(user);
        })();
    }, error, completed);
}


export {
    auth,
    db,

    onAuthStateChanged,

    signInWithEmailAndPassword,
    createUserWithEmailAndPassword,
    signOut,
    clearPhpSession,
    syncPhpSession,

    sendPasswordResetEmail,
    sendEmailVerification,
    verifyPasswordResetCode,
    confirmPasswordReset,

    doc,
    getDoc,
    setDoc,
    updateDoc,
    deleteDoc,

    collection,
    addDoc,

    query,
    where,
    getDocs,
    onSnapshot,

    runTransaction,
    writeBatch,

    arrayUnion,
    serverTimestamp,

    orderBy,
    limit
};