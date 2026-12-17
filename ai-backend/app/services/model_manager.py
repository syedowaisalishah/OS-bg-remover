import os
from collections import OrderedDict
from threading import Lock

import onnxruntime as ort
from rembg.sessions import BiRefNetSessionGeneral, BiRefNetSessionGeneralLite, U2netSession

MODELS = {
    "u2net": "Fast general-purpose background removal",
    "birefnet-general-lite": "Balanced quality and CPU resource usage",
    "birefnet-general": "High-quality general-purpose background removal",
}


class CPUSession:
    def __init__(self, providers):
        self.model_name = self.name()
        options = ort.SessionOptions()
        options.intra_op_num_threads = int(os.getenv("OMP_NUM_THREADS", "2"))
        options.inter_op_num_threads = options.intra_op_num_threads
        # BiRefNet has large intermediate allocations. Avoid keeping them in an arena.
        options.enable_cpu_mem_arena = False
        options.enable_mem_pattern = False
        self.inner_session = ort.InferenceSession(
            self.download_models(), sess_options=options, providers=providers
        )


class CPUU2net(CPUSession, U2netSession):
    pass


class CPUBiRefNetLite(CPUSession, BiRefNetSessionGeneralLite):
    pass


class CPUBiRefNet(CPUSession, BiRefNetSessionGeneral):
    pass


SESSION_CLASSES = {
    session_class.name(): session_class
    for session_class in (CPUU2net, CPUBiRefNetLite, CPUBiRefNet)
}


def new_cpu_session(name, *, providers):
    return SESSION_CLASSES[name](providers)


class ModelUnavailable(Exception):
    pass


class ModelManager:
    def __init__(self, cache_size=1, session_factory=new_cpu_session):
        self.cache_size = cache_size
        self.session_factory = session_factory
        self.sessions = OrderedDict()
        self.lock = Lock()

    def get(self, name):
        if name not in MODELS:
            raise ValueError("Unsupported model")

        with self.lock:
            if name not in self.sessions:
                if len(self.sessions) >= self.cache_size:
                    self.sessions.popitem(last=False)
                try:
                    self.sessions[name] = self.session_factory(
                        name, providers=["CPUExecutionProvider"]
                    )
                except Exception as exc:
                    raise ModelUnavailable(name) from exc
            self.sessions.move_to_end(name)
            return self.sessions[name]
