"use client";
import { useState, useEffect, useCallback, useRef } from 'react';

interface Story {
  id: number;
  url: string;
  tipo: 'imagen' | 'video';
  expiraEn: string;
  vistas: number;
}

interface StoryViewerProps {
  stories: Story[];
  startIndex?: number;
  nombre: string;
  onClose: () => void;
}

const IMAGE_DURATION = 5000;

export default function StoryViewer({ stories, startIndex = 0, nombre, onClose }: StoryViewerProps) {
  const [currentIndex, setCurrentIndex] = useState(startIndex);
  const [progress, setProgress] = useState(0);
  const [paused, setPaused] = useState(false);
  const [holding, setHolding] = useState(false);
  const intervalRef = useRef<ReturnType<typeof setInterval> | null>(null);
  const startTimeRef = useRef<number>(0);
  const pausedElapsedRef = useRef<number>(0);
  const videoRef = useRef<HTMLVideoElement | null>(null);

  const currentStory = stories[currentIndex];

  const clearTimer = useCallback(() => {
    if (intervalRef.current) {
      clearInterval(intervalRef.current);
      intervalRef.current = null;
    }
  }, []);

  const goNext = useCallback(() => {
    clearTimer();
    if (currentIndex < stories.length - 1) {
      setCurrentIndex(prev => prev + 1);
      setProgress(0);
      pausedElapsedRef.current = 0;
    } else {
      onClose();
    }
  }, [currentIndex, stories.length, onClose, clearTimer]);

  const goPrev = useCallback(() => {
    clearTimer();
    if (currentIndex > 0) {
      setCurrentIndex(prev => prev - 1);
      setProgress(0);
      pausedElapsedRef.current = 0;
    }
  }, [currentIndex, clearTimer]);

  const togglePause = useCallback(() => {
    setPaused(prev => !prev);
  }, []);

  // Reset on story change
  useEffect(() => {
    setProgress(0);
    pausedElapsedRef.current = 0;
    startTimeRef.current = Date.now();
  }, [currentIndex]);

  // Auto-advance timer for images
  useEffect(() => {
    if (paused || holding || !currentStory) return;
    if (currentStory.tipo === 'video') return;

    startTimeRef.current = Date.now() - pausedElapsedRef.current;

    intervalRef.current = setInterval(() => {
      const elapsed = Date.now() - startTimeRef.current;
      const pct = Math.min((elapsed / IMAGE_DURATION) * 100, 100);
      setProgress(pct);
      if (pct >= 100) {
        clearTimer();
        goNext();
      }
    }, 50);

    return () => clearTimer();
  }, [currentIndex, paused, holding, currentStory, goNext, clearTimer]);

  // Handle video ended
  const handleVideoEnded = useCallback(() => {
    goNext();
  }, [goNext]);

  // Handle video time update for progress
  const handleVideoTimeUpdate = useCallback(() => {
    if (currentStory.tipo === 'video' && videoRef.current) {
      const video = videoRef.current;
      if (video.duration > 0) {
        setProgress((video.currentTime / video.duration) * 100);
      }
    }
  }, [currentStory.tipo]);

  // Pause/play video when paused/holding state changes
  useEffect(() => {
    if (currentStory.tipo === 'video' && videoRef.current) {
      if (paused || holding) {
        videoRef.current.pause();
      } else {
        videoRef.current.play().catch(() => {});
      }
    }
  }, [paused, holding, currentStory.tipo, currentIndex]);

  // Keyboard controls
  useEffect(() => {
    const handleKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
      if (e.key === 'ArrowLeft') goPrev();
      if (e.key === 'ArrowRight') goNext();
      if (e.key === ' ') { e.preventDefault(); togglePause(); }
    };
    window.addEventListener('keydown', handleKey);
    return () => window.removeEventListener('keydown', handleKey);
  }, [onClose, goPrev, goNext, togglePause]);

  // Handle pointer down - tap zones
  const handlePointerDown = useCallback((e: React.PointerEvent) => {
    const rect = (e.currentTarget as HTMLElement).getBoundingClientRect();
    const x = e.clientX - rect.left;
    const third = rect.width / 3;
    if (x < third) {
      goPrev();
    } else if (x > third * 2) {
      goNext();
    } else {
      setHolding(true);
      if (currentStory.tipo === 'imagen') {
        const elapsed = Date.now() - startTimeRef.current;
        pausedElapsedRef.current = Math.min(elapsed, IMAGE_DURATION);
      }
    }
  }, [goPrev, goNext, currentStory.tipo]);

  const handlePointerUp = useCallback(() => {
    setHolding(false);
  }, []);

  const handlePointerLeave = useCallback(() => {
    setHolding(false);
  }, []);

  if (!currentStory) return null;

  return (
    <div
      className="fixed inset-0 z-[9999] bg-black flex items-center justify-center"
      style={{ touchAction: 'none' }}
    >
      {/* Progress bars */}
      <div className="absolute top-0 left-0 right-0 z-30 flex gap-1 p-2 pt-3">
        {stories.map((_, i) => (
          <div key={i} className="flex-1 h-1 bg-white/30 rounded-full overflow-hidden">
            <div
              className="h-full bg-white rounded-full transition-all duration-100"
              style={{
                width: i < currentIndex ? '100%' :
                       i === currentIndex ? `${progress}%` : '0%'
              }}
            />
          </div>
        ))}
      </div>

      {/* Header: name + close */}
      <div className="absolute top-6 left-0 right-0 z-30 flex items-center justify-between px-4">
        <div className="flex items-center gap-3">
          <div className="w-8 h-8 rounded-full bg-gradient-to-br from-red-500 to-orange-500 flex items-center justify-center overflow-hidden">
            <i className="fas fa-user text-white text-xs"></i>
          </div>
          <span className="text-white text-sm font-semibold drop-shadow-lg">{nombre}</span>
        </div>
        <button
          onClick={onClose}
          className="w-8 h-8 rounded-full bg-black/40 backdrop-blur-sm flex items-center justify-center text-white hover:bg-black/60 transition-colors"
        >
          <i className="fas fa-times"></i>
        </button>
      </div>

      {/* Story content */}
      <div
        className="w-full h-full flex items-center justify-center"
        onPointerDown={handlePointerDown}
        onPointerUp={handlePointerUp}
        onPointerLeave={handlePointerLeave}
      >
        {currentStory.tipo === 'video' ? (
          <video
            ref={videoRef}
            src={currentStory.url}
            className="max-w-full max-h-full object-contain"
            autoPlay
            muted
            playsInline
            onEnded={handleVideoEnded}
            onTimeUpdate={handleVideoTimeUpdate}
          />
        ) : (
          <img
            src={currentStory.url}
            alt="Historia"
            className="max-w-full max-h-full object-contain"
            draggable={false}
          />
        )}
      </div>

      {/* Navigation zones (invisible overlays for tap) */}
      <div className="absolute inset-0 z-10 flex pointer-events-none">
        <div className="flex-1" />
        <div className="flex-1" />
        <div className="flex-1" />
      </div>

      {/* Pause indicator */}
      {(paused || holding) && (
        <div className="absolute inset-0 z-40 flex items-center justify-center pointer-events-none">
          <div className="w-16 h-16 rounded-full bg-black/50 backdrop-blur-sm flex items-center justify-center">
            <i className="fas fa-pause text-white text-2xl"></i>
          </div>
        </div>
      )}

      {/* Story counter */}
      <div className="absolute bottom-4 left-0 right-0 z-30 text-center">
        <span className="text-white/70 text-xs drop-shadow-lg">
          {currentIndex + 1} / {stories.length}
        </span>
      </div>
    </div>
  );
}