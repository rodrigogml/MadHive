import {
  Bookmark, CircleX, Columns2, FilePlus2, Keyboard, Pencil, Redo2, Rows2, Save, SaveAll, SavePlus, Undo2,
  Eye, ListIndentIncrease, ListOrdered, Pilcrow, WrapText,
  Archive, Atom, AudioLines, Award, Binary, Bird, BookBookmark, Braces, BracesSigma, Brackets, CaseSensitive,
  CircleQuestionMark, Coffee, Container, Database, Diff, Feather, Film, FlaskConical, Gem, GitGraph, Hammer, Hash,
  Image, LockKeyhole, NotebookPen, NotebookTabs, Package, PackageOpen, PanelsTopLeft, PenTool, Presentation,
  ScrollText, Sheet, Sigma, SlidersHorizontal, SquareTerminal, TableColumnsSplit, TextAlignStart, Variable,
  Workflow,
  ArrowLeft, ArrowUp, ArrowUpDown, ArrowUpRight, BookOpen, BookOpenText, Box, Check, ChevronDown,
  ChevronLeft, ChevronRight, ChevronUp, CircleAlert, CircleCheck, CircleDashed, CircleMinus,
  CodeXml, Compass, Copy, Download, ExternalLink, FileDiff, Files, FileText, Folder, FolderClosed,
  FolderOpen, Folders, FolderTree, GitBranch, GitCompareArrows, ImageUp, Layers, List, ListChecks, ListTree, ListX, LoaderCircle,
  FolderPlus, Info, LogIn, LogOut, MessageCircleQuestion, MessageSquare, MessageSquareText, Minus, Monitor, Moon,
  Network, PanelLeft, PanelRight, Paperclip, Pin, PinOff, Plus, RefreshCw, RotateCcw, Search, Send, Settings, Share2,
  Shapes, Space, SquareCheck, Sun, SunMoon, Terminal, TextCursorInput, Trash2, TriangleAlert, Type, Upload, UserRound, Wrench, X,
} from '@lucide/vue'
import { h, type Component, type FunctionalComponent } from 'vue'
import icons from '../../../../definitions/iconography/icons.json'
import { fileMarks } from './fileMarks'
import { fileIconId } from './fileTypes'
import WindowSwitcherIcon from '../workspace/WindowSwitcherIcon.vue'
import ControlScaleIcon from './ControlScaleIcon.vue'
import DefinitionCardIcon from './DefinitionCardIcon.vue'
import FolderEnterIcon from './FolderEnterIcon.vue'
import FolderMoveIcon from './FolderMoveIcon.vue'
import FolderSearchIcon from './FolderSearchIcon.vue'
import MadEditorIcon from './MadEditorIcon.vue'
import SaveAndCloseIcon from './SaveAndCloseIcon.vue'
import WebGlobeIcon from './WebGlobeIcon.vue'

const local = {
  ControlScaleIcon, DefinitionCardIcon, FolderEnterIcon, FolderMoveIcon, FolderSearchIcon, MadEditorIcon,
  SaveAndCloseIcon, WebGlobeIcon, WindowSwitcherIcon,
  ...fileMarks,
}

// Importe apenas os desenhos publicados no catálogo para que o bundle não inclua toda a Lucide.
export const symbols: Readonly<Record<string, Component>> = {
  Bookmark, CircleX, Columns2, FilePlus2, Keyboard, Pencil, Redo2, Rows2, Save, SaveAll, SavePlus, Undo2,
  Eye, ListIndentIncrease, ListOrdered, Pilcrow, WrapText,
  Archive, Atom, AudioLines, Award, Binary, Bird, BookBookmark, Braces, BracesSigma, Brackets, CaseSensitive,
  CircleQuestionMark, Coffee, Container, Database, Diff, Feather, Film, FlaskConical, Gem, GitGraph, Hammer, Hash,
  Image, LockKeyhole, NotebookPen, NotebookTabs, Package, PackageOpen, PanelsTopLeft, PenTool, Presentation,
  ScrollText, Sheet, Sigma, SlidersHorizontal, SquareTerminal, TableColumnsSplit, TextAlignStart, Variable,
  Workflow,
  ArrowLeft, ArrowUp, ArrowUpDown, ArrowUpRight, BookOpen, BookOpenText, Box, Check, ChevronDown,
  ChevronLeft, ChevronRight, ChevronUp, CircleAlert, CircleCheck, CircleDashed, CircleMinus,
  CodeXml, Compass, Copy, Download, ExternalLink, FileDiff, Files, FileText, Folder, FolderClosed,
  FolderOpen, Folders, FolderTree, GitBranch, GitCompareArrows, ImageUp, Layers, List, ListChecks, ListTree, ListX, LoaderCircle,
  FolderPlus, Info, LogIn, LogOut, MessageCircleQuestion, MessageSquare, MessageSquareText, Minus, Monitor, Moon,
  Network, PanelLeft, PanelRight, Paperclip, Pin, PinOff, Plus, RefreshCw, RotateCcw, Search, Send, Settings, Share2,
  Shapes, Space, SquareCheck, Sun, SunMoon, Terminal, TextCursorInput, Trash2, TriangleAlert, Type, Upload, UserRound, Wrench, X,
  ...local,
}

// O identificador distingue os usos de um mesmo SVG. A cor vem do contexto via currentColor.
const components = new Map<string, Component>()
for (const entry of icons) {
  if (!Object.hasOwn(symbols, entry.symbol)) continue
  const symbol = symbols[entry.symbol]
  if (entry.patterns) {
    const fileIcon: FunctionalComponent = props => h(symbol, {
      strokeWidth: 1.75, ...props, 'data-icon': entry.id,
    })
    components.set(entry.id, fileIcon)
  } else components.set(entry.id, symbol)
}

export function sourceOf(symbol: string) {
  return Object.hasOwn(local, symbol) ? 'MadHive' : 'Lucide'
}

/** Permite que uma tela peça o ícone pela ação, independentemente da biblioteca de desenho. */
export function iconFor(id: string) {
  const component = components.get(id)
  if (!component) throw new Error('Ícone sem representação para ' + id)
  return component
}

export function fileIconFor(name: string) {
  return iconFor(fileIconId(name))
}
